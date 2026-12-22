import 'package:flutter/material.dart';

import '../../core/app_services.dart';
import '../../core/theme/app_theme.dart';
import '../../shared/status_labels.dart';
import '../../shared/ui/components.dart';
import '../auth/app_controller.dart';
import '../printing/label_preview_screen.dart';
import '../verification/verification_repository.dart';
import '../verification/verify_screen.dart';
import 'operation_card.dart';
import 'sync_engine.dart';

/// Operaciones registradas en este teléfono por el usuario de la sesión, por estado, con el motivo de los conflictos
/// y rechazos. Las pendientes se envían con «Sincronizar». Nada se borra desde aquí.
/// (Rediseño visual: la consulta, el envío y sus reglas no cambian; el filtro por estado es sólo de presentación.)
class OperationsScreen extends StatefulWidget {
  const OperationsScreen({super.key, required this.controller, this.campaignId, this.refreshToken = 0});

  final AppController controller;
  final int? campaignId;
  final int refreshToken;

  @override
  State<OperationsScreen> createState() => _OperationsScreenState();
}

class _OperationsScreenState extends State<OperationsScreen> {
  static const _states = ['PENDIENTE_SINCRONIZACION', 'CONFLICTO', 'RECHAZADA', 'SINCRONIZADA'];

  List<OperationView> _ops = const [];
  List<Map<String, Object?>> _conditions = const [];
  String? _filter;
  bool _syncing = false;
  bool _loaded = false;
  SyncReport? _lastReport;
  String? _lastError;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_loaded) {
      _loaded = true;
      _load();
    }
  }

  @override
  void didUpdateWidget(covariant OperationsScreen old) {
    super.didUpdateWidget(old);
    if (old.refreshToken != widget.refreshToken && !_syncing) {
      _load();
    }
  }

  Future<void> _load() async {
    final services = AppScope.of(context);
    final db = await services.database.open();
    final userId = widget.controller.session?.userId ?? -1;
    final ops = await db.rawQuery('''
      SELECT q.*, COALESCE(a.custom_code, lb.custom_code) AS custom_code, COALESCE(a.type, lb.type) AS type,
             (a.id IS NOT NULL) AS asset_downloaded,
             (SELECT COUNT(*) FROM sync_photos p WHERE p.op_uuid = q.op_uuid) AS photos,
             (SELECT COUNT(*) FROM sync_photos p WHERE p.op_uuid = q.op_uuid AND p.status = 'SUBIDA') AS photos_up,
             (SELECT v.verification_token FROM verifications_server v WHERE v.campaign_id = q.campaign_id AND v.asset_id = q.asset_id) AS server_token
        FROM sync_queue q LEFT JOIN assets a ON a.campaign_id = q.campaign_id AND a.id = q.asset_id
        LEFT JOIN sync_labels lb ON lb.op_uuid = q.op_uuid
       WHERE q.user_id = ? ${widget.campaignId != null ? 'AND q.campaign_id = ${widget.campaignId}' : ''}
       ORDER BY CASE q.status WHEN 'PENDIENTE_SINCRONIZACION' THEN 0 WHEN 'CONFLICTO' THEN 1 WHEN 'RECHAZADA' THEN 2 ELSE 3 END, q.id DESC''',
        [userId]);
    final conditions = await services.assets.catalog('cat_conditions');
    if (mounted) {
      setState(() {
        _ops = ops.map(OperationView.new).toList();
        _conditions = conditions;
      });
    }
  }

  Future<void> _sync() async {
    final services = AppScope.of(context);
    final messenger = ScaffoldMessenger.of(context);
    setState(() {
      _syncing = true;
      _lastError = null;
    });
    try {
      final report = await services.sync.run();
      _lastReport = report;
      messenger.showSnackBar(SnackBar(content: Text(report.stoppedBy == null ? report.toString() : '$report · se detuvo: ${report.stoppedBy}')));
    } catch (e) {
      final msg = widget.controller.handleError(e);
      _lastError = msg;
      if (msg != null) {
        messenger.showSnackBar(SnackBar(content: Text(msg)));
      }
    } finally {
      if (mounted) {
        setState(() => _syncing = false);
        await _load();
      }
    }
  }

  /// Una verificación pendiente que la sincronización todavía no empezó a enviar (sólo existe en el teléfono).
  bool _canEdit(OperationView op) =>
      VerificationRepository.isEditable(op.row) && op.row['asset_downloaded'] != 0 && (widget.controller.session?.can('can_verify') ?? false);

  /// Etiqueta de un bien verificado como HALLADO (pendiente o aceptado y vigente), si el usuario puede imprimir.
  bool _canPrint(OperationView op) =>
      op.found &&
      !op.annulled &&
      (op.status == 'PENDIENTE_SINCRONIZACION' || op.status == 'SINCRONIZADA') &&
      op.row['asset_downloaded'] != 0 &&
      AppScope.of(context).printer != null &&
      printBlockReason(widget.controller) == null;

  Future<void> _edit(OperationView op) async {
    final services = AppScope.of(context);
    final navigator = Navigator.of(context);
    final asset = await services.assets.detail(op.row['campaign_id'] as int, op.row['asset_id'] as int);
    if (asset == null || !mounted) {
      return;
    }
    final saved = await navigator.push<bool>(MaterialPageRoute(
      builder: (_) => VerifyScreen(campaignId: asset.campaignId, asset: asset, editOpUuid: op.opUuid),
    ));
    if (saved == true) {
      await _load();
    }
  }

  void _print(OperationView op) {
    Navigator.of(context).push(MaterialPageRoute<void>(
      builder: (_) => LabelPreviewScreen(controller: widget.controller, campaignId: op.row['campaign_id'] as int, assetId: op.row['asset_id'] as int),
    ));
  }

  void _details(OperationView op) {
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      builder: (context) => SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(AppSpace.lg, 0, AppSpace.lg, AppSpace.xl),
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Row(children: [
              Expanded(child: Text(op.code, style: Theme.of(context).textTheme.titleLarge)),
              StatusBadge(label: op.displayLabel, tone: op.displayTone, icon: op.displayIcon),
            ]),
            if (op.assetType != null) Text(op.assetType!, style: Theme.of(context).textTheme.bodySmall),
            const SizedBox(height: AppSpace.md),
            InfoRow(label: 'Resultado', value: op.found ? 'Hallado' : 'No hallado'),
            if (op.found) InfoRow(label: 'Estado constatado', value: conditionLabel(op.assetStatus, _conditions)),
            InfoRow(label: 'Observaciones', value: op.observations),
            InfoRow(label: 'Registrada', value: formatDateTime(op.row['created_at'])),
            if (op.row['synced_at'] != null) InfoRow(label: 'Confirmada por el servidor', value: formatDateTime(op.row['synced_at'])),
            InfoRow(label: 'Intentos de envío', value: '${op.attempts}'),
            if (op.photos > 0) InfoRow(label: 'Fotos', value: '${op.photosUploaded} de ${op.photos} subidas'),
            InfoRow(label: 'Identificador', value: op.opUuid),
            if (op.annulled) ...[
              const SizedBox(height: AppSpace.md),
              const NoticeCard(
                tone: SyncLabels.annulledTone,
                title: 'Verificación anulada en el servidor',
                message: 'Esta operación se aceptó, pero después la verificación fue anulada desde la web. El bien ya no figura como '
                    'verificado: puede verificarlo de nuevo. La operación se conserva en el historial y no se reenvía.',
              ),
            ],
            if (op.status != 'SINCRONIZADA' && op.lastError != null) ...[
              const SizedBox(height: AppSpace.md),
              NoticeCard(
                tone: op.status == 'PENDIENTE_SINCRONIZACION' ? AppTone.neutral : SyncLabels.tone(op.status),
                title: op.status == 'CONFLICTO' ? 'Motivo del conflicto' : (op.status == 'RECHAZADA' ? 'Motivo del rechazo' : 'Último intento'),
                message: op.lastError!,
              ),
            ],
            if (op.conflictFields.isNotEmpty) ...[
              const SizedBox(height: AppSpace.sm),
              NoticeCard(tone: AppTone.warning, message: 'Cambiaron en el servidor: ${op.conflictFields.join(', ')}. No se aplicó nada; '
                  'revise el bien y, si corresponde, registre una nueva verificación tras volver a descargar.'),
            ],
          ]),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final connectivity = AppScope.of(context).connectivity;
    final counts = {for (final s in _states) s: _ops.where((o) => o.status == s).length};
    final pending = counts['PENDIENTE_SINCRONIZACION']!;
    final visible = _filter == null ? _ops : _ops.where((o) => o.status == _filter).toList();
    return Scaffold(
      appBar: AppBar(title: const Text('Operaciones')),
      body: Column(children: [
        Expanded(
          child: RefreshIndicator(
            onRefresh: _load,
            child: ListView(padding: const EdgeInsets.fromLTRB(AppSpace.lg, AppSpace.sm, AppSpace.lg, AppSpace.xl), children: [
              SingleChildScrollView(
                scrollDirection: Axis.horizontal,
                child: Row(children: [
                  _FilterChip(label: 'Todas (${_ops.length})', selected: _filter == null, onTap: () => setState(() => _filter = null)),
                  for (final s in _states)
                    _FilterChip(
                      key: Key('filter-$s'),
                      label: '${SyncLabels.short(s)} (${counts[s]})',
                      icon: SyncLabels.icon(s),
                      selected: _filter == s,
                      onTap: () => setState(() => _filter = _filter == s ? null : s),
                    ),
                ]),
              ),
              const SizedBox(height: AppSpace.md),
              if (_syncing)
                const NoticeCard(
                  key: Key('sync-progress'),
                  tone: AppTone.info,
                  icon: Icons.sync_rounded,
                  message: 'Sincronizando… Una operación sólo se marca «Sincronizada» cuando el servidor lo confirma.',
                )
              else if (_lastError != null)
                NoticeCard(tone: AppTone.danger, title: 'La sincronización no terminó', message: _lastError!)
              else if (_lastReport != null)
                NoticeCard(
                  tone: _lastReport!.stoppedBy != null || _lastReport!.rejected + _lastReport!.conflicts > 0 ? AppTone.warning : AppTone.success,
                  title: 'Última sincronización',
                  message: _lastReport!.stoppedBy == null ? '${_lastReport!}' : '${_lastReport!} · se detuvo: ${_stopReason(_lastReport!.stoppedBy!)}',
                ),
              if (_syncing || _lastError != null || _lastReport != null) const SizedBox(height: AppSpace.md),
              if (_ops.isEmpty)
                const SectionCard(
                  child: EmptyState(
                    icon: Icons.inbox_outlined,
                    title: 'No hay operaciones registradas.',
                    message: 'Las verificaciones que registre aparecerán aquí hasta que el servidor las confirme.',
                  ),
                )
              else if (visible.isEmpty)
                const EmptyState(icon: Icons.filter_alt_off_outlined, tone: AppTone.neutral, title: 'No hay operaciones con ese estado.')
              else
                for (final op in visible)
                  Padding(
                    padding: const EdgeInsets.only(bottom: AppSpace.sm),
                    child: OperationCard(
                      key: Key('op-${op.opUuid}'),
                      op: op,
                      conditions: _conditions,
                      onTap: () => _details(op),
                      actions: [
                        if (_canEdit(op))
                          OutlinedButton.icon(
                            key: Key('op-edit-${op.opUuid}'),
                            onPressed: _syncing ? null : () => _edit(op),
                            icon: const Icon(Icons.edit_rounded, size: 18),
                            label: const Text('Editar'),
                          ),
                        if (_canPrint(op))
                          IconButton.filledTonal(
                            key: Key('op-print-${op.opUuid}'),
                            tooltip: 'Imprimir etiqueta',
                            onPressed: () => _print(op),
                            icon: const Icon(Icons.print_rounded),
                          ),
                      ],
                    ),
                  ),
            ]),
          ),
        ),
        // Acción de sincronización (texto según la red en vivo; «con red» no implica que algo se haya enviado)
        Container(
          width: double.infinity,   // la barra de acciones ocupa todo el ancho
          decoration: const BoxDecoration(color: AppColors.surface, border: Border(top: BorderSide(color: AppColors.border))),
          padding: const EdgeInsets.fromLTRB(AppSpace.lg, AppSpace.md, AppSpace.lg, AppSpace.md),
          child: SafeArea(
            top: false,
            child: ListenableBuilder(
              listenable: connectivity,
              builder: (context, _) => FilledButton.icon(
                key: const Key('sync-now'),
                // Sin red no se intenta: un intento marca la operación como enviada y ya no podría editarse
                onPressed: _syncing || pending == 0 || !connectivity.online ? null : _sync,
                icon: _syncing
                    ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                    : Icon(connectivity.online ? Icons.sync_rounded : Icons.wifi_off_rounded),
                label: Text(_syncing
                    ? 'Sincronizando…'
                    : (connectivity.online ? 'Sincronizar ($pending)' : 'Sin conexión ($pending pendientes)')),
              ),
            ),
          ),
        ),
      ]),
    );
  }
}

/// Motivo de la detención en lenguaje claro (el código técnico queda entre paréntesis).
String _stopReason(String code) => switch (code) {
      'NETWORK_ERROR' => 'sin conexión con el servidor',
      'TIMEOUT' => 'el servidor no respondió a tiempo',
      'SIN_SESION' => 'no hay sesión iniciada',
      _ => 'error del servidor ($code)',
    };

class _FilterChip extends StatelessWidget {
  const _FilterChip({super.key, required this.label, required this.selected, required this.onTap, this.icon});

  final String label;
  final bool selected;
  final VoidCallback onTap;
  final IconData? icon;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(right: AppSpace.sm),
      child: FilterChip(
        label: Text(label),
        avatar: icon == null ? null : Icon(icon, size: 16),
        selected: selected,
        showCheckmark: false,
        onSelected: (_) => onTap(),
        selectedColor: AppColors.primarySurface,
        side: BorderSide(color: selected ? AppColors.secondary : AppColors.border),
        labelStyle: TextStyle(color: selected ? AppColors.primary : AppColors.text, fontWeight: selected ? FontWeight.w700 : FontWeight.w500),
      ),
    );
  }
}
