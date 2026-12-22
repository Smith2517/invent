import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../core/app_services.dart';
import '../../core/theme/app_theme.dart';
import '../../shared/ui/components.dart';
import '../../shared/widgets.dart';
import '../auth/app_controller.dart';
import '../campaigns/campaign_card.dart';
import '../campaigns/campaign_detail_screen.dart';
import '../campaigns/campaign_models.dart';

/// Inicio: resumen operativo con datos LOCALES fiables (campañas descargadas, su avance según la última descarga o
/// sincronización y la cola de operaciones por estado). No consulta métricas nuevas al servidor.
class DashboardScreen extends StatefulWidget {
  const DashboardScreen({super.key, required this.controller, required this.refreshToken, required this.onNavigate, required this.onScan});

  final AppController controller;
  final int refreshToken;
  final void Function(int tab) onNavigate;
  final VoidCallback onScan;

  @override
  State<DashboardScreen> createState() => _DashboardScreenState();
}

class _DashboardScreenState extends State<DashboardScreen> {
  List<LocalCampaign> _campaigns = const [];
  Map<int, Map<String, int>> _counts = const {};
  Map<String, int> _ops = const {};
  bool _loading = true;
  bool _started = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_started) {
      _started = true;
      _load();
    }
  }

  @override
  void didUpdateWidget(covariant DashboardScreen old) {
    super.didUpdateWidget(old);
    if (old.refreshToken != widget.refreshToken) {
      _load();
    }
  }

  Future<void> _load() async {
    final services = AppScope.of(context);
    final campaigns = await services.campaigns.localCampaigns();
    final counts = <int, Map<String, int>>{};
    for (final c in campaigns) {
      counts[c.id] = await services.campaigns.localCounts(c.id);
    }
    final db = await services.database.open();
    final rows = await db.rawQuery('SELECT status, COUNT(*) AS n FROM sync_queue WHERE user_id = ? GROUP BY status', [widget.controller.session?.userId ?? -1]);
    await widget.controller.refreshOfflineStatus();
    if (mounted) {
      setState(() {
        _campaigns = campaigns;
        _counts = counts;
        _ops = {for (final r in rows) r['status'] as String: r['n'] as int};
        _loading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final s = widget.controller.session;
    final name = (s?.fullName?.trim().isNotEmpty ?? false) ? s!.fullName! : (s?.username ?? '');
    // Cabecera azul a sangre: íconos claros en la barra de estado del sistema
    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.light,
      child: Scaffold(
        body: Stack(
          children: [
            RefreshIndicator(
              onRefresh: _load,
              child: ListView(
                key: const Key('dashboard-list'),
                padding: EdgeInsets.zero,
                children: [
                  _Header(name: name, role: s?.roleName),
                  ListenableBuilder(
                    listenable: widget.controller,
                    builder: (context, _) => ConnectionBanner(offline: widget.controller.offline),
                  ),
                  Padding(
                    padding: const EdgeInsets.fromLTRB(AppSpace.lg, AppSpace.lg, AppSpace.lg, 0),
                    child: SizedBox(
                      height: 64,
                      child: FilledButton.icon(
                        key: const Key('dashboard-scan'),
                        onPressed: widget.onScan,
                        icon: const Icon(Icons.qr_code_scanner_rounded, size: 28),
                        label: const Text('Escanear código de un bien', style: TextStyle(fontSize: 16)),
                      ),
                    ),
                  ),
                  Padding(
                    padding: const EdgeInsets.fromLTRB(AppSpace.lg, AppSpace.xl, AppSpace.lg, AppSpace.sm),
                    child: Text('Operaciones en este teléfono', style: Theme.of(context).textTheme.titleSmall),
                  ),
                  Padding(
                    padding: const EdgeInsets.symmetric(horizontal: AppSpace.lg),
                    // Filas de altura intrínseca (no una cuadrícula de proporción fija): se adaptan al tamaño de texto del teléfono
                    child: StatGrid(
                      children: [
                        StatCard(
                          key: const Key('stat-pending'),
                          label: 'Pendientes de sincronizar',
                          value: '${_ops['PENDIENTE_SINCRONIZACION'] ?? 0}',
                          icon: Icons.schedule,
                          onTap: () => widget.onNavigate(3),
                        ),
                        StatCard(
                          label: 'Sincronizadas',
                          value: '${_ops['SINCRONIZADA'] ?? 0}',
                          icon: Icons.cloud_done_outlined,
                          tone: AppTone.success,
                          onTap: () => widget.onNavigate(3),
                        ),
                        StatCard(
                          label: 'En conflicto',
                          value: '${_ops['CONFLICTO'] ?? 0}',
                          icon: Icons.warning_amber_rounded,
                          tone: (_ops['CONFLICTO'] ?? 0) > 0 ? AppTone.warning : AppTone.neutral,
                          onTap: () => widget.onNavigate(3),
                        ),
                        StatCard(
                          label: 'Rechazadas',
                          value: '${_ops['RECHAZADA'] ?? 0}',
                          icon: Icons.block,
                          tone: (_ops['RECHAZADA'] ?? 0) > 0 ? AppTone.danger : AppTone.neutral,
                          onTap: () => widget.onNavigate(3),
                        ),
                      ],
                    ),
                  ),
                  Padding(
                    padding: const EdgeInsets.fromLTRB(AppSpace.lg, AppSpace.xl, AppSpace.sm, AppSpace.sm),
                    child: Row(
                      children: [
                        Expanded(child: Text('Campañas en este teléfono', style: Theme.of(context).textTheme.titleSmall)),
                        TextButton(onPressed: () => widget.onNavigate(1), child: const Text('Ver asignadas')),
                      ],
                    ),
                  ),
                  if (_loading)
                    const Padding(
                      padding: EdgeInsets.all(AppSpace.xl),
                      child: Center(child: CircularProgressIndicator()),
                    )
                  else if (_campaigns.isEmpty)
                    Padding(
                      padding: const EdgeInsets.symmetric(horizontal: AppSpace.lg),
                      child: SectionCard(
                        child: EmptyState(
                          icon: Icons.cloud_download_outlined,
                          title: 'Aún no hay campañas descargadas',
                          message: 'Descargue una campaña asignada para trabajar sin conexión.',
                          action: OutlinedButton.icon(
                            onPressed: () => widget.onNavigate(1),
                            icon: const Icon(Icons.list_alt_rounded),
                            label: const Text('Ver campañas asignadas'),
                          ),
                        ),
                      ),
                    )
                  else
                    for (final c in _campaigns)
                      Padding(
                        padding: const EdgeInsets.fromLTRB(AppSpace.lg, 0, AppSpace.lg, AppSpace.md),
                        child: CampaignCard.local(
                          c,
                          key: Key('dashboard-campaign-${c.id}'),
                          counts: _counts[c.id],
                          onTap: () async {
                            await Navigator.of(context).push(
                              MaterialPageRoute(
                                builder: (_) => CampaignDetailScreen(controller: widget.controller, campaignId: c.id),
                              ),
                            );
                            await _load();
                          },
                        ),
                      ),
                  const SizedBox(height: AppSpace.xl),
                ],
              ),
            ),
            // Franja azul fija detrás de la barra de estado: al desplazar, el contenido claro no queda bajo íconos blancos
            Positioned(
              top: 0,
              left: 0,
              right: 0,
              height: MediaQuery.paddingOf(context).top,
              child: const ColoredBox(color: AppColors.primary),
            ),
          ],
        ),
      ),
    );
  }
}

class _Header extends StatelessWidget {
  const _Header({required this.name, this.role});

  final String name;
  final String? role;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: const BoxDecoration(
        color: AppColors.primary,
        borderRadius: BorderRadius.vertical(bottom: Radius.circular(AppRadius.xl)),
      ),
      padding: EdgeInsets.fromLTRB(AppSpace.lg, MediaQuery.paddingOf(context).top + AppSpace.lg, AppSpace.lg, AppSpace.xl),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.center,
            children: [
              // Placa blanca: el logotipo conserva sus colores sobre el azul
              const Flexible(child: FittedBox(fit: BoxFit.scaleDown, alignment: Alignment.centerLeft, child: InstitutionalLogo(height: 30, onDark: true))),
              const SizedBox(width: AppSpace.md),
              Column(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  const Text('INVENT', style: TextStyle(color: Colors.white, fontSize: 16, fontWeight: FontWeight.w800)),
                  Text('Control físico de bienes', style: TextStyle(color: Colors.white.withValues(alpha: 0.8), fontSize: 12)),
                ],
              ),
            ],
          ),
          const SizedBox(height: AppSpace.xl),
          const Text(
            'Inventario EPS RIOJA',
            key: Key('institutional-greeting'),
            style: TextStyle(color: Colors.white, fontSize: 22, fontWeight: FontWeight.w700),
          ),
          const SizedBox(height: AppSpace.xs),
          Text(name, key: const Key('header-user'), style: const TextStyle(color: Colors.white, fontSize: 14, fontWeight: FontWeight.w600)),
          if (role != null) Text(role!, style: TextStyle(color: Colors.white.withValues(alpha: 0.8))),
        ],
      ),
    );
  }
}
