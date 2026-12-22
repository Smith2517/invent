import 'package:flutter/material.dart';

import '../../core/app_services.dart';
import '../../core/theme/app_theme.dart';
import '../../shared/ui/components.dart';
import '../auth/app_controller.dart';
import '../campaigns/campaign_models.dart';
import 'asset_repository.dart';
import 'asset_screen.dart';
import 'scanner_screen.dart';

/// Escaneo dentro de una campaña descargada (misma lógica de siempre: AssetRepository.resolve). Si el bien está en lo
/// descargado se abre su ficha; si no, se explica qué es según la respuesta REAL disponible. Nunca se crea un bien.
Future<void> scanInCampaign(BuildContext context, AppController controller, int campaignId) async {
  final services = AppScope.of(context);
  final navigator = Navigator.of(context);
  final code = await navigator.push<String>(MaterialPageRoute(builder: (_) => const ScannerScreen()));
  if (code == null || !context.mounted) {
    return;
  }
  try {
    final r = await services.assets.resolve(campaignId, code, online: services.connectivity.online);
    if (!context.mounted) {
      return;
    }
    switch (r) {
      case FoundLocally(:final assetId):
        await navigator.push(MaterialPageRoute(
          builder: (_) => AssetScreen(controller: controller, campaignId: campaignId, assetId: assetId),
        ));
      case NotDownloaded():
        await showScanResult(context, r);
    }
  } catch (e) {
    final msg = controller.handleError(e);
    if (msg != null && context.mounted) {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(msg)));
    }
  }
}

/// Resultado de un código que NO está en lo descargado, diferenciado por su causa.
Future<void> showScanResult(BuildContext context, NotDownloaded r) {
  final (title, tone, icon) = switch (r.status) {
    'IN_SCOPE' => ('Bien no descargado', AppTone.warning, Icons.cloud_download_outlined),
    'OUT_OF_SCOPE' => ('Fuera de su asignación', AppTone.warning, Icons.do_not_disturb_on_outlined),
    'DISCHARGED' => ('Bien dado de baja', AppTone.neutral, Icons.archive_outlined),
    'NOT_FOUND' => ('Código inexistente', AppTone.danger, Icons.search_off_rounded),
    _ => ('No está en los datos descargados', AppTone.info, Icons.wifi_off_rounded),
  };
  return showModalBottomSheet<void>(
    context: context,
    builder: (context) => SafeArea(
      child: SingleChildScrollView(
        padding: const EdgeInsets.fromLTRB(AppSpace.lg, 0, AppSpace.lg, AppSpace.lg),
        child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          EmptyState(icon: icon, title: title, message: r.message, tone: tone),
          FilledButton(key: const Key('scan-result-close'), onPressed: () => Navigator.of(context).pop(), child: const Text('Entendido')),
        ]),
      ),
    ),
  );
}

/// Elige la campaña descargada en la que escanear (si hay una sola, la usa directamente).
Future<LocalCampaign?> pickCampaignForScan(BuildContext context, List<LocalCampaign> campaigns) async {
  if (campaigns.length == 1) {
    return campaigns.single;
  }
  return showModalBottomSheet<LocalCampaign>(
    context: context,
    builder: (context) => SafeArea(
      child: ListView(shrinkWrap: true, padding: const EdgeInsets.fromLTRB(AppSpace.lg, 0, AppSpace.lg, AppSpace.lg), children: [
        Text('¿En qué campaña escanea?', style: Theme.of(context).textTheme.titleMedium),
        const SizedBox(height: AppSpace.md),
        for (final c in campaigns)
          Padding(
            padding: const EdgeInsets.only(bottom: AppSpace.sm),
            child: ListTile(
              shape: RoundedRectangleBorder(borderRadius: AppRadius.control, side: const BorderSide(color: AppColors.border)),
              leading: const Icon(Icons.inventory_2_outlined),
              title: Text('${c.year} · ${c.title}'),
              subtitle: Text(c.scopeLabel),
              onTap: () => Navigator.of(context).pop(c),
            ),
          ),
      ]),
    ),
  );
}
