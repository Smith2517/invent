import 'dart:async';

import 'package:flutter/material.dart';

import '../../core/app_services.dart';
import '../../core/theme/app_theme.dart';
import '../../shared/status_labels.dart';
import '../../shared/ui/components.dart';
import '../../shared/widgets.dart';
import '../assets/asset_screen.dart';
import '../assets/scan_flow.dart';
import '../auth/app_controller.dart';
import '../sync/operations_screen.dart';
import 'campaign_models.dart';

/// Detalle de una campaña descargada: cabecera, avance, acciones y bienes con búsqueda (funciona sin conexión).
/// (Rediseño visual: la carga, la búsqueda local y el escaneo usan la misma lógica de antes.)
class CampaignDetailScreen extends StatefulWidget {
  const CampaignDetailScreen({super.key, required this.controller, required this.campaignId});

  final AppController controller;
  final int campaignId;

  @override
  State<CampaignDetailScreen> createState() => _CampaignDetailScreenState();
}

class _CampaignDetailScreenState extends State<CampaignDetailScreen> {
  LocalCampaign? _campaign;
  Map<String, int> _counts = const {};
  List<LocalAsset> _assets = const [];
  List<Map<String, Object?>> _conditions = const [];
  String _search = '';
  int? _officeId;
  List<({int id, String name, int count})> _offices = const [];
  bool _loaded = false;
  Timer? _debounce;
  int _query = 0;   // sólo se muestra el resultado de la última búsqueda (las anteriores se descartan)

  @override
  void dispose() {
    _debounce?.cancel();
    super.dispose();
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_loaded) {
      _loaded = true;
      _load();
    }
  }

  Future<void> _load() async {
    final services = AppScope.of(context);
    final repo = services.campaigns;
    final campaign = await repo.localCampaign(widget.campaignId);
    final counts = await repo.localCounts(widget.campaignId);
    final offices = await repo.localOffices(widget.campaignId);
    // Si la oficina elegida ya no tiene bienes en la campaña, se vuelve a «Todas»
    if (_officeId != null && !offices.any((o) => o.id == _officeId)) {
      _officeId = null;
    }
    final query = ++_query;
    final assets = await repo.localAssets(widget.campaignId, search: _search, officeId: _officeId);
    final conditions = await services.assets.catalog('cat_conditions');
    if (mounted && query == _query) {
      setState(() {
        _campaign = campaign;
        _counts = counts;
        _assets = assets;
        _offices = offices;
        _conditions = conditions;
      });
    }
  }

  /// Búsqueda en los datos DESCARGADOS (base local del teléfono, sin internet). Se espera a que el usuario deje de
  /// escribir (300 ms) y sólo se vuelve a consultar la lista de bienes, no toda la pantalla.
  void _searchChanged(String v) {
    _search = v;
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 300), _filter);
  }

  Future<void> _filter() async {
    final query = ++_query;
    final assets = await AppScope.of(context).campaigns.localAssets(widget.campaignId, search: _search, officeId: _officeId);
    if (mounted && query == _query) {
      setState(() => _assets = assets);
    }
  }

  Future<void> _open(int assetId) async {
    await Navigator.of(context).push(MaterialPageRoute(
      builder: (_) => AssetScreen(controller: widget.controller, campaignId: widget.campaignId, assetId: assetId),
    ));
    await _load();
  }

  Future<void> _scan() async {
    await scanInCampaign(context, widget.controller, widget.campaignId);
    await _load();
  }

  Future<void> _operations() async {
    await Navigator.of(context).push(MaterialPageRoute(builder: (_) => OperationsScreen(controller: widget.controller, campaignId: widget.campaignId)));
    await _load();
  }

  @override
  Widget build(BuildContext context) {
    final c = _campaign;
    final expired = widget.controller.offline?.expired ?? false;
    return Scaffold(
      appBar: AppBar(title: Text(c == null ? 'Campaña' : 'Campaña ${c.year}'), actions: [
        IconButton(key: const Key('open-operations'), tooltip: 'Operaciones y sincronización', icon: const Icon(Icons.sync_alt_rounded), onPressed: _operations),
      ]),
      floatingActionButton: FloatingActionButton.extended(
        key: const Key('scan'),
        onPressed: _scan,
        icon: const Icon(Icons.qr_code_scanner_rounded),
        label: const Text('Escanear'),
      ),
      body: CustomScrollView(slivers: [
        SliverToBoxAdapter(child: ConnectionBanner(offline: widget.controller.offline)),
        if (c != null)
          SliverToBoxAdapter(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(AppSpace.lg, AppSpace.md, AppSpace.lg, 0),
              child: SectionCard(
                child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                  Text(c.title, style: Theme.of(context).textTheme.titleLarge),
                  const SizedBox(height: AppSpace.xs),
                  Text('Alcance: ${c.scopeLabel}', style: Theme.of(context).textTheme.bodySmall),
                  const SizedBox(height: AppSpace.md),
                  Wrap(spacing: AppSpace.sm, runSpacing: AppSpace.sm, children: [
                    StatusBadge(
                      label: c.status == 'OPEN' ? 'Abierta' : 'Cerrada',
                      tone: c.status == 'OPEN' ? AppTone.success : AppTone.neutral,
                      icon: c.status == 'OPEN' ? Icons.lock_open_rounded : Icons.lock_outline_rounded,
                      dense: true,
                    ),
                    StatusBadge(label: 'Descargada ${formatDateTime(c.downloadedAt)}', tone: AppTone.info, icon: Icons.offline_pin_outlined, dense: true),
                  ]),
                  const SizedBox(height: AppSpace.lg),
                  ProgressSummary(
                    done: _counts['verified'] ?? 0,
                    total: _counts['assets'] ?? 0,
                    caption: 'Verificados en el servidor según la última descarga o sincronización',
                  ),
                  const SizedBox(height: AppSpace.md),
                  Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Expanded(child: _MiniStat(label: 'Bienes', value: '${_counts['assets'] ?? 0}', icon: Icons.inventory_2_outlined)),
                    Expanded(child: _MiniStat(label: 'Verificados', value: '${_counts['verified'] ?? 0}', icon: Icons.fact_check_outlined)),
                    Expanded(
                      child: _MiniStat(
                        key: const Key('detail-pending'),
                        label: 'Pendientes de sincronizar',
                        value: '${_counts['pending'] ?? 0}',
                        icon: Icons.schedule,
                        onTap: _operations,
                      ),
                    ),
                  ]),
                  if (expired) ...[
                    const SizedBox(height: AppSpace.md),
                    const NoticeCard(
                      tone: AppTone.danger,
                      message: 'Plazo sin conexión vencido: la verificación queda bloqueada hasta renovar la sesión en línea.',
                    ),
                  ],
                ]),
              ),
            ),
          ),
        SliverToBoxAdapter(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(AppSpace.lg, AppSpace.lg, AppSpace.lg, AppSpace.sm),
            child: TextField(
              key: const Key('asset-search'),
              decoration: const InputDecoration(
                prefixIcon: Icon(Icons.search_rounded),
                hintText: 'Código, denominación, marca, serie u oficina',
              ),
              onChanged: _searchChanged,
            ),
          ),
        ),
        // Filtro por oficina: sólo las oficinas con bienes en esta campaña (sin conexión, de la descarga)
        if (_offices.length > 1)
          SliverToBoxAdapter(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(AppSpace.lg, 0, AppSpace.lg, AppSpace.sm),
              child: DropdownButtonFormField<int?>(
                key: const Key('office-filter'),
                initialValue: _officeId,
                isExpanded: true,
                decoration: const InputDecoration(prefixIcon: Icon(Icons.apartment_rounded), labelText: 'Oficina'),
                items: [
                  DropdownMenuItem<int?>(value: null, child: Text('Todas las oficinas (${_counts['assets'] ?? 0})')),
                  for (final o in _offices)
                    DropdownMenuItem<int?>(value: o.id, child: Text('${o.name} (${o.count})', overflow: TextOverflow.ellipsis)),
                ],
                onChanged: (v) {
                  _officeId = v;
                  _debounce?.cancel();
                  _filter();
                },
              ),
            ),
          ),
        if (_assets.isEmpty)
          SliverToBoxAdapter(
            child: EmptyState(
              icon: Icons.search_off_rounded,
              tone: AppTone.neutral,
              title: 'Sin bienes para mostrar.',
              message: _search.isEmpty && _officeId == null
                  ? null
                  : _search.isEmpty
                      ? 'La oficina elegida no tiene bienes DESCARGADOS en esta campaña.'
                      : 'Ningún bien DESCARGADO coincide con «$_search»${_officeId == null ? '' : ' en la oficina elegida'}. '
                          'Si escanea el código, se confirma con el servidor.',
            ),
          )
        else
          SliverPadding(
            padding: const EdgeInsets.fromLTRB(AppSpace.lg, 0, AppSpace.lg, 96),
            sliver: SliverList.separated(
              itemCount: _assets.length,
              separatorBuilder: (_, _) => const SizedBox(height: AppSpace.sm),
              itemBuilder: (context, i) => _AssetTile(asset: _assets[i], conditions: _conditions, onTap: () => _open(_assets[i].id)),
            ),
          ),
      ]),
    );
  }
}

class _MiniStat extends StatelessWidget {
  const _MiniStat({super.key, required this.label, required this.value, required this.icon, this.onTap});

  final String label;
  final String value;
  final IconData icon;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      borderRadius: AppRadius.control,
      onTap: onTap,
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: AppSpace.xs, horizontal: 2),
        child: Column(children: [
          Icon(icon, size: 18, color: AppColors.secondary),
          const SizedBox(height: 2),
          Text(value, style: Theme.of(context).textTheme.titleLarge),
          Text(label, textAlign: TextAlign.center, maxLines: 2, style: Theme.of(context).textTheme.bodySmall),
        ]),
      ),
    );
  }
}

/// Bien de la lista: código, denominación, oficina/ubicación, estado de conservación y estado de verificación.
class _AssetTile extends StatelessWidget {
  const _AssetTile({required this.asset, required this.conditions, required this.onTap});

  final LocalAsset asset;
  final List<Map<String, Object?>> conditions;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final a = asset;
    // Operación local anulada después en el servidor: sin verificación vigente → «Anulada en el servidor»;
    // si ya hay otra verificación vigente, se muestra la del servidor.
    final (label, tone, icon) = a.localAnnulled && a.verifiedFound == null
        ? (SyncLabels.annulledLabel, SyncLabels.annulledTone, SyncLabels.annulledIcon)
        : a.localStatus != null && !a.localAnnulled
        ? (SyncLabels.label(a.localStatus), SyncLabels.tone(a.localStatus), SyncLabels.icon(a.localStatus))
        : switch (a.verifiedFound) {
            1 => ('Hallado', AppTone.success, Icons.check_circle_outline),
            0 => ('No hallado', AppTone.warning, Icons.help_outline),
            _ => ('Sin verificar', AppTone.neutral, Icons.radio_button_unchecked),
          };
    final place = [
      if (a.officeName != null) a.officeName!,
      if (a.locationName != null) a.locationName!,
      if (a.officeName == null && a.locationName == null) 'Sin oficina ni ubicación',
    ].join(' · ');
    return Material(
      key: Key('asset-${a.id}'),
      color: AppColors.surface,
      shape: RoundedRectangleBorder(borderRadius: AppRadius.card, side: const BorderSide(color: AppColors.border)),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(AppSpace.md),
          child: Row(children: [
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(a.customCode ?? '(sin código)',
                    style: const TextStyle(fontWeight: FontWeight.w800, color: AppColors.primary, fontFeatures: [FontFeature.tabularFigures()])),
                const SizedBox(height: 2),
                Text(a.type ?? '', maxLines: 2, overflow: TextOverflow.ellipsis, style: Theme.of(context).textTheme.titleMedium?.copyWith(fontSize: 14)),
                const SizedBox(height: 2),
                Text([place, if (a.assetStatus != null) conditionLabel(a.assetStatus, conditions)].join(' · '), style: Theme.of(context).textTheme.bodySmall),
                const SizedBox(height: AppSpace.sm),
                StatusBadge(label: label, tone: tone, icon: icon, dense: true),
              ]),
            ),
            const Icon(Icons.chevron_right, color: AppColors.textMuted),
          ]),
        ),
      ),
    );
  }
}
