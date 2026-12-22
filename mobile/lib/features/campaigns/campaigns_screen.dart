import 'package:flutter/material.dart';

import '../../core/app_services.dart';
import '../../core/theme/app_theme.dart';
import '../../shared/ui/components.dart';
import '../../shared/widgets.dart';
import '../auth/app_controller.dart';
import 'campaign_card.dart';
import 'campaign_detail_screen.dart';
import 'campaign_models.dart';

/// Campañas: las descargadas en el teléfono (disponibles sin conexión) y las asignadas en el servidor (con conexión).
/// (Rediseño visual: la carga, la descarga transaccional y el manejo de errores no cambian.)
class CampaignsScreen extends StatefulWidget {
  const CampaignsScreen({super.key, required this.controller, this.refreshToken = 0});

  final AppController controller;

  /// Cambia cuando la navegación vuelve a esta pestaña: se recargan los datos.
  final int refreshToken;

  @override
  State<CampaignsScreen> createState() => _CampaignsScreenState();
}

class _CampaignsScreenState extends State<CampaignsScreen> {
  List<LocalCampaign> _local = const [];
  Map<int, Map<String, int>> _counts = const {};
  List<RemoteCampaign>? _remote;
  String? _remoteError;
  bool _loadingRemote = false;
  int? _downloading;
  DownloadProgress? _progress;
  bool _started = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_started) {
      _started = true;
      _reload();
    }
  }

  @override
  void didUpdateWidget(covariant CampaignsScreen old) {
    super.didUpdateWidget(old);
    if (old.refreshToken != widget.refreshToken && _downloading == null) {
      _reload();
    }
  }

  Future<void> _reload() async {
    final services = AppScope.of(context);
    final local = await services.campaigns.localCampaigns();
    final counts = <int, Map<String, int>>{};
    for (final c in local) {
      counts[c.id] = await services.campaigns.localCounts(c.id);
    }
    if (!mounted) {
      return;
    }
    setState(() {
      _local = local;
      _counts = counts;
    });
    await widget.controller.refreshOfflineStatus();
    if (services.connectivity.online) {
      await _loadRemote();
    }
  }

  Future<void> _loadRemote() async {
    final services = AppScope.of(context);
    setState(() {
      _loadingRemote = true;
      _remoteError = null;
    });
    try {
      final remote = await services.campaigns.fetchAssigned();
      if (mounted) {
        setState(() => _remote = remote);
      }
      // Se retiran las copias locales que el servidor ya no autoriza; si había alguna, se vuelve a leer lo local
      if (await services.campaigns.retireUnassigned(remote) > 0) {
        final local = await services.campaigns.localCampaigns();
        final counts = <int, Map<String, int>>{for (final c in local) c.id: await services.campaigns.localCounts(c.id)};
        if (mounted) {
          setState(() {
            _local = local;
            _counts = counts;
          });
        }
      }
    } catch (e) {
      final msg = widget.controller.handleError(e);
      if (mounted) {
        setState(() => _remoteError = msg);
      }
    } finally {
      if (mounted) {
        setState(() => _loadingRemote = false);
      }
    }
  }

  Future<void> _download(RemoteCampaign c) async {
    final services = AppScope.of(context);
    final messenger = ScaffoldMessenger.of(context);
    setState(() {
      _downloading = c.id;
      _progress = null;
    });
    try {
      final r = await services.campaigns.download(c.id, onProgress: (p) {
        if (mounted) {
          setState(() => _progress = p);
        }
      });
      messenger.showSnackBar(SnackBar(content: Text('Campaña ${c.year} descargada: ${r.assets} bienes.')));
      await _reload();
    } catch (e) {
      final msg = e is DownloadException ? e.message : widget.controller.handleError(e);
      if (msg != null) {
        messenger.showSnackBar(SnackBar(content: Text('No se descargó (nada se modificó): $msg')));
      }
    } finally {
      if (mounted) {
        setState(() => _downloading = null);
      }
    }
  }

  Future<void> _open(LocalCampaign c) async {
    await Navigator.of(context).push(MaterialPageRoute(
      builder: (_) => CampaignDetailScreen(controller: widget.controller, campaignId: c.id),
    ));
    await _reload();
  }

  @override
  Widget build(BuildContext context) {
    final services = AppScope.of(context);
    return Scaffold(
      appBar: AppBar(
        title: const Text('Campañas'),
        actions: [
          IconButton(tooltip: 'Actualizar', onPressed: _downloading == null ? _reload : null, icon: const Icon(Icons.refresh_rounded)),
        ],
      ),
      body: Column(children: [
        ListenableBuilder(
          listenable: widget.controller,
          builder: (context, _) => ConnectionBanner(offline: widget.controller.offline),
        ),
        Expanded(
          child: ListenableBuilder(
            listenable: services.connectivity,
            builder: (context, _) => RefreshIndicator(
              onRefresh: _reload,
              child: ListView(padding: const EdgeInsets.fromLTRB(AppSpace.lg, AppSpace.sm, AppSpace.lg, AppSpace.xl), children: [
                _header(context, 'En este teléfono', Icons.offline_pin_outlined, 'Disponibles sin conexión'),
                if (_local.isEmpty)
                  const SectionCard(
                    child: EmptyState(
                      icon: Icons.inbox_outlined,
                      title: 'Ninguna campaña descargada todavía.',
                      message: 'Descargue una de las campañas asignadas para trabajar sin conexión.',
                    ),
                  )
                else
                  for (final c in _local)
                    Padding(
                      padding: const EdgeInsets.only(bottom: AppSpace.md),
                      child: CampaignCard.local(c, key: Key('local-campaign-${c.id}'), counts: _counts[c.id], onTap: () => _open(c)),
                    ),
                const SizedBox(height: AppSpace.lg),
                _header(context, 'Asignadas en el servidor', Icons.cloud_outlined, 'Requiere conexión'),
                if (!services.connectivity.online)
                  const NoticeCard(
                    tone: AppTone.warning,
                    icon: Icons.wifi_off_rounded,
                    message: 'Sin conexión: se muestran sólo las campañas descargadas.',
                  )
                else if (_loadingRemote)
                  const Padding(padding: EdgeInsets.all(AppSpace.xl), child: Center(child: CircularProgressIndicator()))
                else if (_remoteError != null)
                  NoticeCard(
                    tone: AppTone.danger,
                    title: 'No se pudo consultar el servidor',
                    message: _remoteError!,
                    action: TextButton.icon(onPressed: _loadRemote, icon: const Icon(Icons.refresh_rounded), label: const Text('Reintentar')),
                  )
                else if (_remote != null && _remote!.isEmpty)
                  const SectionCard(
                    child: EmptyState(
                      icon: Icons.assignment_late_outlined,
                      title: 'No tiene campañas abiertas asignadas.',
                      message: 'Una campaña abierta debe asignársele desde la web para aparecer aquí.',
                      tone: AppTone.neutral,
                    ),
                  )
                else
                  for (final c in _remote ?? const <RemoteCampaign>[]) _remoteCard(c),
              ]),
            ),
          ),
        ),
      ]),
    );
  }

  Widget _header(BuildContext context, String title, IconData icon, String caption) => Padding(
        padding: const EdgeInsets.only(top: AppSpace.sm, bottom: AppSpace.sm),
        child: Row(children: [
          Icon(icon, size: 18, color: AppColors.secondary),
          const SizedBox(width: AppSpace.sm),
          Text(title, style: Theme.of(context).textTheme.titleSmall),
          const Spacer(),
          Text(caption, style: Theme.of(context).textTheme.bodySmall),
        ]),
      );

  Widget _remoteCard(RemoteCampaign c) {
    final local = _local.where((l) => l.id == c.id).firstOrNull;
    final upToDate = local != null && local.dataVersion == c.dataVersion;
    final busy = _downloading == c.id;
    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpace.md),
      child: CampaignCard(
        key: Key('remote-campaign-${c.id}'),
        year: c.year,
        title: c.title,
        status: c.status,
        scope: c.scopeLabel,
        assetCount: c.assetCount,
        download: local == null ? DownloadState.notDownloaded : (upToDate ? DownloadState.upToDate : DownloadState.serverChanged),
        action: busy
            ? Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                Text(
                  _progress == null ? 'Preparando la descarga…' : 'Descargando ${_progress!.received} de ${_progress!.total} bienes…',
                  style: Theme.of(context).textTheme.bodySmall,
                ),
                const SizedBox(height: 6),
                ClipRRect(
                  borderRadius: BorderRadius.circular(999),
                  child: LinearProgressIndicator(
                    value: _progress == null || _progress!.total == 0 ? null : _progress!.received / _progress!.total,
                  ),
                ),
              ])
            : (local == null
                ? FilledButton.icon(
                    key: Key('download-${c.id}'),
                    onPressed: _downloading == null ? () => _download(c) : null,
                    icon: const Icon(Icons.download_rounded),
                    label: const Text('Descargar'),
                  )
                : OutlinedButton.icon(
                    key: Key('download-${c.id}'),
                    onPressed: _downloading == null ? () => _download(c) : null,
                    icon: const Icon(Icons.sync_rounded),
                    label: const Text('Volver a descargar'),
                  )),
      ),
    );
  }
}
