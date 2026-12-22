import 'dart:convert';

import 'package:flutter/material.dart';

import '../../core/theme/app_theme.dart';
import '../../shared/status_labels.dart';
import '../../shared/ui/components.dart';
import 'verification_standing.dart';

/// Lectura de una fila de la sync_queue para presentarla (sin modificarla).
class OperationView {
  OperationView(this.row) : payload = jsonDecode(row['payload'] as String) as Map<String, dynamic>;

  final Map<String, Object?> row;
  final Map<String, dynamic> payload;

  String get status => row['status'] as String;
  String get opUuid => row['op_uuid'] as String;
  bool get found => payload['found'] == 1;
  String? get assetStatus => payload['asset_status'] as String?;
  String? get observations => (payload['observations'] as String?)?.trim().isEmpty ?? true ? null : payload['observations'] as String;
  String get code => (row['custom_code'] as String?) ?? 'Bien ${row['asset_id']}';
  String? get assetType => row['type'] as String?;
  String? get lastError => row['last_error'] as String?;
  int get attempts => (row['attempts'] as int?) ?? 0;
  int get photos => (row['photos'] as int?) ?? 0;
  int get photosUploaded => (row['photos_up'] as int?) ?? 0;

  /// SINCRONIZADA, pero la web anuló después su verificación (confirmado por el servidor o según la verificación vigente
  /// descargada, si la consulta trae `server_token`). El estado de la sync_queue no cambia: es un estado DERIVADO.
  /// Si el bien ya no está descargado (se retiró por dejar de estar asignado), no se conoce su verificación vigente:
  /// sólo cuenta la confirmación del servidor.
  bool get annulled => VerificationStanding.isAnnulled(
      status: status,
      serverResult: row['server_result'] as String?,
      serverTokenKnown: row.containsKey('server_token') && row['asset_downloaded'] != 0,
      serverToken: row['server_token'] as String?);

  String get displayLabel => annulled ? SyncLabels.annulledLabel : SyncLabels.label(status);
  AppTone get displayTone => annulled ? SyncLabels.annulledTone : SyncLabels.tone(status);
  IconData get displayIcon => annulled ? SyncLabels.annulledIcon : SyncLabels.icon(status);

  /// Campos que cambiaron en el servidor (conflicto ASSET_CHANGED), si el servidor los informó.
  List<String> get conflictFields {
    if (status != 'CONFLICTO' || row['server_result'] == null) {
      return const [];
    }
    final r = jsonDecode(row['server_result'] as String) as Map<String, dynamic>;
    final c = ((r['original'] ?? r) as Map)['conflict'] as Map?;
    return ((c?['fields'] as List?) ?? const []).map((e) => '$e').toList();
  }
}

/// Tarjeta de operación local: bien, resultado, estado real de la sync_queue, motivo y fecha.
class OperationCard extends StatelessWidget {
  const OperationCard({super.key, required this.op, required this.conditions, this.onTap, this.actions = const []});

  final OperationView op;
  final List<Map<String, Object?>> conditions;
  final VoidCallback? onTap;

  /// Botones al pie de la tarjeta (p. ej. Editar o Imprimir etiqueta).
  final List<Widget> actions;

  @override
  Widget build(BuildContext context) {
    final tone = op.displayTone;
    return Material(
      color: AppColors.surface,
      shape: RoundedRectangleBorder(
        borderRadius: AppRadius.card,
        side: BorderSide(color: (op.status == 'SINCRONIZADA' && !op.annulled) || op.status == 'PENDIENTE_SINCRONIZACION' ? AppColors.border : tone.foreground.withValues(alpha: 0.4)),
      ),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(AppSpace.lg),
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Row(children: [
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(op.code, style: Theme.of(context).textTheme.titleMedium?.copyWith(fontFeatures: const [FontFeature.tabularFigures()])),
                  if (op.assetType != null)
                    Text(op.assetType!, maxLines: 1, overflow: TextOverflow.ellipsis, style: Theme.of(context).textTheme.bodySmall),
                ]),
              ),
              StatusBadge(label: op.displayLabel, tone: tone, icon: op.displayIcon, dense: true),
            ]),
            const SizedBox(height: AppSpace.sm),
            Wrap(spacing: AppSpace.sm, runSpacing: AppSpace.xs, children: [
              StatusBadge(
                label: op.found ? 'Hallado' : 'No hallado',
                tone: AppTone.neutral,
                icon: op.found ? Icons.check_circle_outline : Icons.help_outline,
                dense: true,
              ),
              if (op.found && op.assetStatus != null)
                StatusBadge(label: conditionLabel(op.assetStatus, conditions), tone: AppTone.neutral, icon: Icons.build_circle_outlined, dense: true),
              if (op.photos > 0)
                StatusBadge(label: 'Fotos ${op.photosUploaded}/${op.photos} subidas', tone: AppTone.neutral, icon: Icons.photo_camera_outlined, dense: true),
            ]),
            if (op.status != 'SINCRONIZADA' && op.lastError != null) ...[
              const SizedBox(height: AppSpace.sm),
              Text('Motivo: ${op.lastError}', style: TextStyle(color: op.status == 'PENDIENTE_SINCRONIZACION' ? AppColors.textMuted : tone.foreground)),
            ],
            if (op.annulled) ...[
              const SizedBox(height: AppSpace.sm),
              Text('Se aceptó, pero la verificación fue anulada en el servidor: el bien ya no figura como verificado.',
                  style: TextStyle(color: tone.foreground)),
            ],
            if (op.conflictFields.isNotEmpty) ...[
              const SizedBox(height: AppSpace.xs),
              Text('Cambiaron en el servidor: ${op.conflictFields.join(', ')}', style: TextStyle(color: tone.foreground, fontWeight: FontWeight.w600)),
            ],
            const SizedBox(height: AppSpace.sm),
            Text('Registrada ${formatDateTime(op.row['created_at'])} · intentos ${op.attempts}', style: Theme.of(context).textTheme.bodySmall),
            if (actions.isNotEmpty) ...[
              const SizedBox(height: AppSpace.sm),
              Wrap(alignment: WrapAlignment.end, spacing: AppSpace.sm, runSpacing: AppSpace.xs, children: actions),
            ],
          ]),
        ),
      ),
    );
  }
}
