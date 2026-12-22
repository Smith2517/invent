import 'package:flutter/material.dart';

import '../../core/theme/app_theme.dart';
import '../../shared/status_labels.dart';
import '../../shared/ui/components.dart';
import 'campaign_models.dart';

/// Estado de DESCARGA en este teléfono (distinto del estado de apertura de la campaña en el servidor).
enum DownloadState { notDownloaded, upToDate, serverChanged, downloaded }

/// Tarjeta de campaña. Muestra por separado: estado de la campaña (abierta/cerrada) y estado de la descarga.
class CampaignCard extends StatelessWidget {
  const CampaignCard({
    super.key,
    required this.year,
    required this.title,
    required this.status,
    required this.scope,
    required this.download,
    this.assetCount,
    this.downloadedAt,
    this.progress,
    this.pending,
    this.onTap,
    this.action,
  });

  /// Campaña descargada (datos locales), con su avance según la última descarga o sincronización.
  factory CampaignCard.local(LocalCampaign c, {Key? key, Map<String, int>? counts, VoidCallback? onTap}) => CampaignCard(
        key: key,
        year: c.year,
        title: c.title,
        status: c.status,
        scope: c.scopeLabel,
        download: DownloadState.downloaded,
        assetCount: c.assetTotal,
        downloadedAt: c.downloadedAt,
        progress: counts == null
            ? null
            : ProgressSummary(
                done: counts['verified'] ?? 0,
                total: counts['assets'] ?? 0,
                caption: 'Verificados en el servidor según la última descarga o sincronización',
              ),
        pending: counts?['pending'],
        onTap: onTap,
      );

  final int year;
  final String title;
  final String status;
  final String scope;
  final DownloadState download;
  final int? assetCount;
  final DateTime? downloadedAt;
  final Widget? progress;
  final int? pending;
  final VoidCallback? onTap;
  final Widget? action;

  @override
  Widget build(BuildContext context) {
    final open = status == 'OPEN';
    final (dlLabel, dlTone, dlIcon) = switch (download) {
      DownloadState.notDownloaded => ('No descargada', AppTone.neutral, Icons.cloud_download_outlined),
      DownloadState.upToDate => ('Descarga al día', AppTone.success, Icons.offline_pin_outlined),
      DownloadState.serverChanged => ('Hay cambios en el servidor', AppTone.warning, Icons.sync_problem_outlined),
      DownloadState.downloaded => ('En este teléfono', AppTone.info, Icons.offline_pin_outlined),
    };
    return Material(
      color: AppColors.surface,
      shape: RoundedRectangleBorder(borderRadius: AppRadius.card, side: const BorderSide(color: AppColors.border)),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(AppSpace.lg),
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Container(
                width: 48,
                height: 48,
                alignment: Alignment.center,
                decoration: BoxDecoration(color: AppColors.primarySurface, borderRadius: BorderRadius.circular(AppRadius.md)),
                child: Text('$year', style: const TextStyle(color: AppColors.primary, fontWeight: FontWeight.w800, fontSize: 12)),
              ),
              const SizedBox(width: AppSpace.md),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(title, style: Theme.of(context).textTheme.titleMedium),
                  const SizedBox(height: 2),
                  Text(scope, style: Theme.of(context).textTheme.bodySmall),
                ]),
              ),
              if (onTap != null) const Icon(Icons.chevron_right, color: AppColors.textMuted),
            ]),
            const SizedBox(height: AppSpace.md),
            Wrap(spacing: AppSpace.sm, runSpacing: AppSpace.sm, children: [
              StatusBadge(
                label: open ? 'Abierta' : 'Cerrada',
                tone: open ? AppTone.success : AppTone.neutral,
                icon: open ? Icons.lock_open_rounded : Icons.lock_outline_rounded,
                dense: true,
              ),
              StatusBadge(label: dlLabel, tone: dlTone, icon: dlIcon, dense: true),
              if (assetCount != null)
                StatusBadge(label: '$assetCount bienes', tone: AppTone.neutral, icon: Icons.inventory_2_outlined, dense: true),
              if ((pending ?? 0) > 0)
                StatusBadge(label: '$pending por sincronizar', tone: AppTone.info, icon: Icons.schedule, dense: true),
            ]),
            if (progress != null) ...[const SizedBox(height: AppSpace.md), progress!],
            if (downloadedAt != null) ...[
              const SizedBox(height: AppSpace.sm),
              Text('Descargada: ${formatDateTime(downloadedAt)}', style: Theme.of(context).textTheme.bodySmall),
            ],
            if (action != null) ...[const SizedBox(height: AppSpace.md), action!],
          ]),
        ),
      ),
    );
  }
}
