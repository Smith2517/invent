import 'package:flutter/material.dart';

import '../../core/theme/app_theme.dart';

/// Etiqueta de estado: icono + texto (nunca sólo color).
class StatusBadge extends StatelessWidget {
  const StatusBadge({super.key, required this.label, required this.tone, this.icon, this.dense = false});

  final String label;
  final AppTone tone;
  final IconData? icon;
  final bool dense;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: EdgeInsets.symmetric(horizontal: dense ? AppSpace.sm : 10, vertical: dense ? 3 : 5),
      decoration: BoxDecoration(color: tone.background, borderRadius: BorderRadius.circular(999)),
      child: Row(mainAxisSize: MainAxisSize.min, children: [
        if (icon != null) ...[Icon(icon, size: dense ? 14 : 16, color: tone.foreground), const SizedBox(width: 5)],
        Flexible(
          child: Text(label,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(color: tone.foreground, fontSize: dense ? 11 : 12, fontWeight: FontWeight.w700)),
        ),
      ]),
    );
  }
}

/// Tarjeta de sección con título, icono opcional y contenido. Una tarjeta = una unidad de información.
class SectionCard extends StatelessWidget {
  const SectionCard({super.key, this.title, this.icon, this.trailing, this.subtitle, required this.child, this.padding, this.tone});

  final String? title;
  final IconData? icon;
  final Widget? trailing;

  /// Texto auxiliar bajo el título (no compite por el ancho del título).
  final Widget? subtitle;
  final Widget child;
  final EdgeInsetsGeometry? padding;

  /// Si se indica, la tarjeta toma un borde del color del tono (avisos).
  final AppTone? tone;

  @override
  Widget build(BuildContext context) {
    return Container(
      decoration: BoxDecoration(
        color: tone?.background ?? AppColors.surface,
        borderRadius: AppRadius.card,
        border: Border.all(color: tone == null ? AppColors.border : tone!.foreground.withValues(alpha: 0.35)),
      ),
      padding: padding ?? const EdgeInsets.all(AppSpace.lg),
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        if (title != null) ...[
          Row(children: [
            if (icon != null) ...[
              Icon(icon, size: 20, color: tone?.foreground ?? AppColors.secondary),
              const SizedBox(width: AppSpace.sm),
            ],
            Expanded(child: Text(title!, style: Theme.of(context).textTheme.titleSmall)),
            ?trailing,
          ]),
          if (subtitle != null) Padding(padding: EdgeInsets.only(left: icon != null ? 28 : 0, top: 2), child: subtitle),
          const SizedBox(height: AppSpace.md),
        ],
        child,
      ]),
    );
  }
}

/// Cifra destacada con su etiqueta (sólo para datos fiables disponibles en el teléfono).
class StatCard extends StatelessWidget {
  const StatCard({super.key, required this.label, required this.value, required this.icon, this.tone = AppTone.info, this.onTap});

  final String label;
  final String value;
  final IconData icon;
  final AppTone tone;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: AppColors.surface,
      shape: RoundedRectangleBorder(borderRadius: AppRadius.card, side: const BorderSide(color: AppColors.border)),
      child: InkWell(
        borderRadius: AppRadius.card,
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(AppSpace.md),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [
              Container(
                padding: const EdgeInsets.all(6),
                decoration: BoxDecoration(color: tone.background, borderRadius: BorderRadius.circular(AppRadius.sm)),
                child: Icon(icon, size: 18, color: tone.foreground),
              ),
              const SizedBox(width: AppSpace.sm),
              Expanded(child: Text(value, style: Theme.of(context).textTheme.headlineSmall?.copyWith(color: AppColors.text))),
            ]),
            const SizedBox(height: AppSpace.sm),
            Text(label, style: Theme.of(context).textTheme.bodySmall),
          ]),
        ),
      ),
    );
  }
}

/// Estado vacío: icono, título, explicación y acción opcional.
class EmptyState extends StatelessWidget {
  const EmptyState({super.key, required this.icon, required this.title, this.message, this.action, this.tone = AppTone.info});

  final IconData icon;
  final String title;
  final String? message;
  final Widget? action;
  final AppTone tone;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: AppSpace.xl, vertical: AppSpace.xl),
      child: Column(mainAxisSize: MainAxisSize.min, children: [
        Container(
          padding: const EdgeInsets.all(AppSpace.lg),
          decoration: BoxDecoration(color: tone.background, shape: BoxShape.circle),
          child: Icon(icon, size: 34, color: tone.foreground),
        ),
        const SizedBox(height: AppSpace.lg),
        Text(title, textAlign: TextAlign.center, style: Theme.of(context).textTheme.titleMedium),
        if (message != null) ...[
          const SizedBox(height: AppSpace.sm),
          Text(message!, textAlign: TextAlign.center, style: Theme.of(context).textTheme.bodyMedium?.copyWith(color: AppColors.textMuted)),
        ],
        if (action != null) ...[const SizedBox(height: AppSpace.lg), action!],
      ]),
    );
  }
}

/// Aviso en línea (error, advertencia o información) con icono y texto.
class NoticeCard extends StatelessWidget {
  const NoticeCard({super.key, required this.message, this.title, this.tone = AppTone.info, this.icon, this.action});

  final String message;
  final String? title;
  final AppTone tone;
  final IconData? icon;
  final Widget? action;

  IconData get _icon =>
      icon ??
      switch (tone) {
        AppTone.danger => Icons.error_outline,
        AppTone.warning => Icons.warning_amber_rounded,
        AppTone.success => Icons.check_circle_outline,
        _ => Icons.info_outline,
      };

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(AppSpace.md),
      decoration: BoxDecoration(
        color: tone.background,
        borderRadius: AppRadius.control,
        border: Border.all(color: tone.foreground.withValues(alpha: 0.3)),
      ),
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Icon(_icon, color: tone.foreground, size: 22),
        const SizedBox(width: AppSpace.md),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            if (title != null) Text(title!, style: TextStyle(color: tone.foreground, fontWeight: FontWeight.w700)),
            Text(message, style: TextStyle(color: tone == AppTone.neutral ? AppColors.text : tone.foreground)),
            if (action != null) Padding(padding: const EdgeInsets.only(top: AppSpace.sm), child: action),
          ]),
        ),
      ]),
    );
  }
}

/// Fila «etiqueta / valor» para fichas.
class InfoRow extends StatelessWidget {
  const InfoRow({super.key, required this.label, required this.value, this.icon});

  final String label;
  final String? value;
  final IconData? icon;

  @override
  Widget build(BuildContext context) {
    final empty = value == null || value!.trim().isEmpty;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        if (icon != null) ...[Icon(icon, size: 18, color: AppColors.textMuted), const SizedBox(width: AppSpace.sm)],
        Expanded(flex: 4, child: Text(label, style: Theme.of(context).textTheme.bodySmall)),
        const SizedBox(width: AppSpace.sm),
        Expanded(
          flex: 6,
          child: Text(empty ? '—' : value!,
              style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                    fontWeight: FontWeight.w600,
                    color: empty ? AppColors.textMuted : AppColors.text,
                  )),
        ),
      ]),
    );
  }
}

/// Barra de progreso con cifra y leyenda que explica de dónde sale el dato.
class ProgressSummary extends StatelessWidget {
  const ProgressSummary({super.key, required this.done, required this.total, required this.caption});

  final int done;
  final int total;
  final String caption;

  @override
  Widget build(BuildContext context) {
    final ratio = total == 0 ? 0.0 : (done / total).clamp(0.0, 1.0);
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Row(children: [
        Text('${(ratio * 100).round()} %', style: Theme.of(context).textTheme.titleMedium?.copyWith(color: AppColors.primary)),
        const SizedBox(width: AppSpace.sm),
        Expanded(child: Text('$done de $total', style: Theme.of(context).textTheme.bodySmall)),
      ]),
      const SizedBox(height: 6),
      ClipRRect(borderRadius: BorderRadius.circular(999), child: LinearProgressIndicator(value: ratio)),
      const SizedBox(height: 6),
      Text(caption, style: Theme.of(context).textTheme.bodySmall),
    ]);
  }
}

/// Pantalla de carga breve con la marca.
class LoadingView extends StatelessWidget {
  const LoadingView({super.key, this.message = 'Abriendo el almacenamiento cifrado…'});

  final String message;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: Center(
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          const InstitutionalLogo(height: 44),
          const SizedBox(height: AppSpace.xl),
          const SizedBox(width: 28, height: 28, child: CircularProgressIndicator(strokeWidth: 3)),
          const SizedBox(height: AppSpace.md),
          Text(message, style: Theme.of(context).textTheme.bodySmall),
        ]),
      ),
    );
  }
}

/// Marca institucional (icono en bloque azul).
class BrandMark extends StatelessWidget {
  const BrandMark({super.key, this.size = 48, this.inverted = false});

  final double size;
  final bool inverted;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        color: inverted ? Colors.white.withValues(alpha: 0.14) : AppColors.primary,
        borderRadius: BorderRadius.circular(size * 0.28),
      ),
      child: Icon(Icons.inventory_2_outlined, color: Colors.white, size: size * 0.55),
    );
  }
}

/// Logotipo institucional de EPS RIOJA S.A. (copia exacta de `eps-rioja-logo.png`), siempre con su proporción
/// original (BoxFit.contain). [onDark]: sobre fondo azul se coloca en una placa blanca para conservar sus colores.
class InstitutionalLogo extends StatelessWidget {
  const InstitutionalLogo({super.key, this.height = 48, this.onDark = false});

  static const String asset = 'assets/branding/eps_rioja_logo.png';

  /// Proporción del archivo original (2076 × 466 px).
  static const double aspectRatio = 2076 / 466;

  final double height;
  final bool onDark;

  @override
  Widget build(BuildContext context) {
    final image = Image.asset(
      asset,
      key: const Key('institutional-logo'),
      height: height,
      width: height * aspectRatio,
      fit: BoxFit.contain,
      filterQuality: FilterQuality.medium,
      semanticLabel: 'EPS RIOJA S.A.',
      errorBuilder: (_, _, _) => SizedBox(height: height, width: height * aspectRatio),
    );
    if (!onDark) {
      return image;
    }
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: AppSpace.md, vertical: AppSpace.sm),
      decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(AppRadius.md)),
      child: image,
    );
  }
}

/// Cifras en filas de dos, con altura intrínseca (crece con el texto en vez de desbordarse).
class StatGrid extends StatelessWidget {
  const StatGrid({super.key, required this.children});

  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final rows = <Widget>[];
    for (var i = 0; i < children.length; i += 2) {
      if (i > 0) {
        rows.add(const SizedBox(height: AppSpace.md));
      }
      rows.add(IntrinsicHeight(
        child: Row(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          Expanded(child: children[i]),
          const SizedBox(width: AppSpace.md),
          Expanded(child: i + 1 < children.length ? children[i + 1] : const SizedBox()),
        ]),
      ));
    }
    return Column(children: rows);
  }
}
