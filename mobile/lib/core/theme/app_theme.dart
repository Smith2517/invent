import 'package:flutter/material.dart';

/// Paleta institucional de Invent EPS. Los colores de estado (verde, ámbar, rojo) se reservan para información que
/// realmente los necesita (sincronización, conflictos, errores, PARA BAJA).
abstract final class AppColors {
  static const Color primary = Color(0xFF173B67);
  static const Color secondary = Color(0xFF245B93);
  static const Color primarySurface = Color(0xFFEAF2FB);
  static const Color background = Color(0xFFF4F7FB);
  static const Color surface = Color(0xFFFFFFFF);
  static const Color text = Color(0xFF172B4D);
  static const Color textMuted = Color(0xFF65758B);
  static const Color success = Color(0xFF16845B);
  static const Color warning = Color(0xFFA86708);
  static const Color danger = Color(0xFFC53939);
  static const Color border = Color(0xFFE0E7F0);

  // Fondos suaves derivados (para etiquetas y avisos)
  static const Color successSurface = Color(0xFFE6F4EE);
  static const Color warningSurface = Color(0xFFFBF1E1);
  static const Color dangerSurface = Color(0xFFFBE9E9);
  static const Color neutralSurface = Color(0xFFF0F3F7);
}

/// Espaciados (múltiplos de 4).
abstract final class AppSpace {
  static const double xs = 4;
  static const double sm = 8;
  static const double md = 12;
  static const double lg = 16;
  static const double xl = 24;
  static const double xxl = 32;
}

/// Radios de borde.
abstract final class AppRadius {
  static const double sm = 8;
  static const double md = 12;
  static const double lg = 16;
  static const double xl = 24;

  static BorderRadius get card => BorderRadius.circular(lg);
  static BorderRadius get control => BorderRadius.circular(md);
}

/// Sombra muy sutil para tarjetas destacadas (la mayoría usa sólo borde).
abstract final class AppShadow {
  static const List<BoxShadow> soft = [BoxShadow(color: Color(0x0F173B67), blurRadius: 12, offset: Offset(0, 4))];
}

/// Tono semántico de etiquetas, avisos y cifras.
enum AppTone {
  neutral(AppColors.textMuted, AppColors.neutralSurface),
  info(AppColors.secondary, AppColors.primarySurface),
  success(AppColors.success, AppColors.successSurface),
  warning(AppColors.warning, AppColors.warningSurface),
  danger(AppColors.danger, AppColors.dangerSurface);

  const AppTone(this.foreground, this.background);
  final Color foreground;
  final Color background;
}

abstract final class AppTheme {
  static ThemeData light() {
    const scheme = ColorScheme(
      brightness: Brightness.light,
      primary: AppColors.primary,
      onPrimary: Colors.white,
      primaryContainer: AppColors.primarySurface,
      onPrimaryContainer: AppColors.primary,
      secondary: AppColors.secondary,
      onSecondary: Colors.white,
      secondaryContainer: AppColors.primarySurface,
      onSecondaryContainer: AppColors.primary,
      tertiary: AppColors.warning,
      onTertiary: Colors.white,
      error: AppColors.danger,
      onError: Colors.white,
      errorContainer: AppColors.dangerSurface,
      onErrorContainer: AppColors.danger,
      surface: AppColors.surface,
      onSurface: AppColors.text,
      onSurfaceVariant: AppColors.textMuted,
      outline: AppColors.border,
      outlineVariant: AppColors.border,
      surfaceContainerLowest: AppColors.surface,
      surfaceContainerLow: AppColors.surface,
      surfaceContainer: AppColors.background,
      surfaceContainerHigh: AppColors.neutralSurface,
      surfaceContainerHighest: AppColors.neutralSurface,
    );
    final base = ThemeData(colorScheme: scheme, useMaterial3: true);
    final text = Typography.englishLike2021.merge(base.textTheme.apply(bodyColor: AppColors.text, displayColor: AppColors.text).copyWith(
          headlineSmall: base.textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w700, color: AppColors.text, letterSpacing: -0.2),
          titleLarge: base.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w700, color: AppColors.text),
          titleMedium: base.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w600, color: AppColors.text),
          titleSmall: base.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700, color: AppColors.text, letterSpacing: 0.2),
          bodyLarge: base.textTheme.bodyLarge?.copyWith(color: AppColors.text),
          bodyMedium: base.textTheme.bodyMedium?.copyWith(color: AppColors.text),
          bodySmall: base.textTheme.bodySmall?.copyWith(color: AppColors.textMuted),
          labelLarge: base.textTheme.labelLarge?.copyWith(fontWeight: FontWeight.w600),
          labelMedium: base.textTheme.labelMedium?.copyWith(color: AppColors.textMuted, fontWeight: FontWeight.w600),
        ))
        // Letra un punto más chica en toda la app (pedido del usuario, 2026-11-11). Se parte de los tamaños M3
        // (englishLike2021, los mismos que aplica ThemeData) porque el textTheme base no los trae.
        .apply(fontSizeDelta: -1);
    final controlShape = RoundedRectangleBorder(borderRadius: AppRadius.control);
    OutlineInputBorder outline(Color c, [double w = 1]) =>
        OutlineInputBorder(borderRadius: AppRadius.control, borderSide: BorderSide(color: c, width: w));
    return base.copyWith(
      scaffoldBackgroundColor: AppColors.background,
      textTheme: text,
      appBarTheme: AppBarTheme(
        backgroundColor: AppColors.background,
        foregroundColor: AppColors.text,
        surfaceTintColor: Colors.transparent,
        elevation: 0,
        scrolledUnderElevation: 0.5,
        centerTitle: false,
        titleTextStyle: text.titleLarge,
      ),
      cardTheme: CardThemeData(
        color: AppColors.surface,
        surfaceTintColor: Colors.transparent,
        elevation: 0,
        margin: EdgeInsets.zero,
        shape: RoundedRectangleBorder(borderRadius: AppRadius.card, side: const BorderSide(color: AppColors.border)),
      ),
      dividerTheme: const DividerThemeData(color: AppColors.border, thickness: 1, space: 1),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: AppColors.surface,
        contentPadding: const EdgeInsets.symmetric(horizontal: AppSpace.lg, vertical: 14),
        border: outline(AppColors.border),
        enabledBorder: outline(AppColors.border),
        focusedBorder: outline(AppColors.secondary, 1.6),
        errorBorder: outline(AppColors.danger),
        focusedErrorBorder: outline(AppColors.danger, 1.6),
        labelStyle: const TextStyle(color: AppColors.textMuted),
        errorStyle: const TextStyle(color: AppColors.danger, fontWeight: FontWeight.w500),
        errorMaxLines: 3,
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          minimumSize: const Size(64, 52),
          padding: const EdgeInsets.symmetric(horizontal: AppSpace.lg),
          shape: controlShape,
          textStyle: const TextStyle(fontSize: 15, fontWeight: FontWeight.w600),
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          minimumSize: const Size(64, 52),
          padding: const EdgeInsets.symmetric(horizontal: AppSpace.lg),
          shape: controlShape,
          foregroundColor: AppColors.primary,
          side: const BorderSide(color: AppColors.border),
          textStyle: const TextStyle(fontSize: 14, fontWeight: FontWeight.w600),
        ),
      ),
      textButtonTheme: TextButtonThemeData(
        style: TextButton.styleFrom(foregroundColor: AppColors.secondary, minimumSize: const Size(48, 44), shape: controlShape),
      ),
      floatingActionButtonTheme: FloatingActionButtonThemeData(
        backgroundColor: AppColors.primary,
        foregroundColor: Colors.white,
        elevation: 2,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(AppRadius.lg)),
      ),
      navigationBarTheme: NavigationBarThemeData(
        backgroundColor: AppColors.surface,
        surfaceTintColor: Colors.transparent,
        indicatorColor: AppColors.primarySurface,
        height: 72,
        labelTextStyle: WidgetStateProperty.resolveWith(
          (s) => TextStyle(
            // 11 px y el mismo peso: «Operaciones» no se parte con la escala de texto del teléfono
            fontSize: 11,
            letterSpacing: -0.1,
            fontWeight: FontWeight.w600,
            color: s.contains(WidgetState.selected) ? AppColors.primary : AppColors.textMuted,
          ),
        ),
        iconTheme: WidgetStateProperty.resolveWith(
          (s) => IconThemeData(color: s.contains(WidgetState.selected) ? AppColors.primary : AppColors.textMuted),
        ),
      ),
      segmentedButtonTheme: SegmentedButtonThemeData(
        style: SegmentedButton.styleFrom(
          minimumSize: const Size(64, 48),
          selectedBackgroundColor: AppColors.primarySurface,
          selectedForegroundColor: AppColors.primary,
          side: const BorderSide(color: AppColors.border),
          shape: controlShape,
        ),
      ),
      snackBarTheme: SnackBarThemeData(
        behavior: SnackBarBehavior.floating,
        backgroundColor: AppColors.text,
        shape: RoundedRectangleBorder(borderRadius: AppRadius.control),
      ),
      dialogTheme: DialogThemeData(
        backgroundColor: AppColors.surface,
        surfaceTintColor: Colors.transparent,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(AppRadius.xl)),
      ),
      bottomSheetTheme: const BottomSheetThemeData(
        backgroundColor: AppColors.surface,
        surfaceTintColor: Colors.transparent,
        showDragHandle: true,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(AppRadius.xl))),
      ),
      progressIndicatorTheme: const ProgressIndicatorThemeData(
        color: AppColors.secondary,
        linearTrackColor: AppColors.primarySurface,
        linearMinHeight: 8,
      ),
      listTileTheme: const ListTileThemeData(iconColor: AppColors.secondary),
    );
  }
}
