import 'package:flutter/material.dart';

import '../../core/app_services.dart';
import '../../core/theme/app_theme.dart';
import '../../shared/ui/components.dart';
import '../assets/scan_flow.dart';
import '../auth/app_controller.dart';
import '../campaigns/campaigns_screen.dart';
import '../profile/profile_screen.dart';
import '../sync/operations_screen.dart';
import 'dashboard_screen.dart';

/// Navegación principal (inferior): Inicio · Campañas · Escanear · Operaciones · Perfil.
/// «Escanear» no es una pantalla: abre el lector sobre una campaña descargada (el mismo flujo del detalle de campaña).
class HomeShell extends StatefulWidget {
  const HomeShell({super.key, required this.controller});

  final AppController controller;

  @override
  State<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends State<HomeShell> {
  static const _scanTab = 2;
  int _index = 0;
  int _refresh = 0;

  void _go(int tab) {
    if (tab == _scanTab) {
      _scan();
      return;
    }
    setState(() {
      _index = tab;
      _refresh++;   // al cambiar de pestaña se recargan los datos locales
    });
  }

  Future<void> _scan() async {
    final services = AppScope.of(context);
    final campaigns = await services.campaigns.localCampaigns();
    if (!mounted) {
      return;
    }
    if (campaigns.isEmpty) {
      await showModalBottomSheet<void>(
        context: context,
        builder: (context) => SafeArea(
          child: SingleChildScrollView(
            padding: const EdgeInsets.fromLTRB(AppSpace.lg, 0, AppSpace.lg, AppSpace.lg),
            child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              const EmptyState(
                icon: Icons.cloud_download_outlined,
                title: 'Primero descargue una campaña',
                message: 'El lector busca los bienes en los datos descargados de una campaña asignada.',
              ),
              FilledButton(
                onPressed: () {
                  Navigator.of(context).pop();
                  _go(1);
                },
                child: const Text('Ir a Campañas'),
              ),
            ]),
          ),
        ),
      );
      return;
    }
    final campaign = await pickCampaignForScan(context, campaigns);
    if (campaign == null || !mounted) {
      return;
    }
    await scanInCampaign(context, widget.controller, campaign.id);
    if (mounted) {
      setState(() => _refresh++);
    }
  }

  @override
  Widget build(BuildContext context) {
    final pages = <int, Widget>{
      0: DashboardScreen(controller: widget.controller, refreshToken: _refresh, onNavigate: _go, onScan: _scan),
      1: CampaignsScreen(controller: widget.controller, refreshToken: _refresh),
      3: OperationsScreen(controller: widget.controller, refreshToken: _refresh),
      4: ProfileScreen(controller: widget.controller),
    };
    final order = pages.keys.toList();
    return Scaffold(
      body: IndexedStack(index: order.indexOf(_index), children: pages.values.toList()),
      bottomNavigationBar: NavigationBar(
        key: const Key('main-nav'),
        selectedIndex: _index,
        onDestinationSelected: _go,
        destinations: [
          const NavigationDestination(icon: Icon(Icons.home_outlined), selectedIcon: Icon(Icons.home_rounded), label: 'Inicio'),
          const NavigationDestination(icon: Icon(Icons.list_alt_outlined), selectedIcon: Icon(Icons.list_alt_rounded), label: 'Campañas'),
          NavigationDestination(
            icon: Container(
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 4),
              decoration: BoxDecoration(color: AppColors.primary, borderRadius: BorderRadius.circular(999), boxShadow: AppShadow.soft),
              child: const Icon(Icons.qr_code_scanner_rounded, color: Colors.white),
            ),
            label: 'Escanear',
          ),
          const NavigationDestination(icon: Icon(Icons.sync_alt_outlined), selectedIcon: Icon(Icons.sync_alt_rounded), label: 'Operaciones'),
          const NavigationDestination(icon: Icon(Icons.person_outline_rounded), selectedIcon: Icon(Icons.person_rounded), label: 'Perfil'),
        ],
      ),
    );
  }
}
