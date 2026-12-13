/// The look, in one place, light and dark.
///
/// Mirrors the web dashboard's tokens so the two read as one product, and leans on the
/// platform where the platform has an opinion: a Cupertino page transition on iOS, the
/// system font on both, Material 3 shapes underneath.
library;

import 'package:material_ui/material_ui.dart';
import 'package:flutter/services.dart';

class Tone {
  const Tone._();

  static const brand = Color(0xFF4F46E5);
  static const brandDeep = Color(0xFF3730A3);
  static const positive = Color(0xFF059669);
  static const negative = Color(0xFFDC2626);
  static const warning = Color(0xFFD97706);
  static const info = Color(0xFF0284C7);
}

class AppTheme {
  const AppTheme._();

  static ThemeData light() => _build(Brightness.light);

  static ThemeData dark() => _build(Brightness.dark);

  static ThemeData _build(Brightness brightness) {
    final isDark = brightness == Brightness.dark;

    final scheme = ColorScheme.fromSeed(seedColor: Tone.brand, brightness: brightness).copyWith(
      surface: isDark ? const Color(0xFF0B1220) : const Color(0xFFF8FAFC),
      surfaceContainer: isDark ? const Color(0xFF111A2B) : Colors.white,
      surfaceContainerHigh: isDark ? const Color(0xFF16213A) : Colors.white,
      error: Tone.negative,
    );

    final text = isDark ? const Color(0xFFE8EDF7) : const Color(0xFF0F172A);
    final muted = isDark ? const Color(0xFF9FB0CA) : const Color(0xFF475569);

    return ThemeData(
      useMaterial3: true,
      brightness: brightness,
      colorScheme: scheme,
      scaffoldBackgroundColor: scheme.surface,
      // The numeral font matters more than the text font here: figures must line up
      // column to column, which means tabular digits everywhere a figure appears.
      fontFamilyFallback: const ['SF Pro Text', 'Roboto', 'Noto Sans Arabic', 'Arial'],
      textTheme: _textTheme(text, muted),
      appBarTheme: AppBarTheme(
        backgroundColor: scheme.surface,
        surfaceTintColor: Colors.transparent,
        elevation: 0,
        scrolledUnderElevation: 0.5,
        centerTitle: false,
        titleTextStyle: TextStyle(
          color: text,
          fontSize: 19,
          fontWeight: FontWeight.w700,
          letterSpacing: -0.2,
        ),
        systemOverlayStyle: isDark ? SystemUiOverlayStyle.light : SystemUiOverlayStyle.dark,
      ),
      cardTheme: CardThemeData(
        color: scheme.surfaceContainer,
        surfaceTintColor: Colors.transparent,
        elevation: 0,
        margin: EdgeInsets.zero,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(16),
          side: BorderSide(color: isDark ? const Color(0xFF223049) : const Color(0xFFE2E8F0)),
        ),
      ),
      dividerTheme: DividerThemeData(
        color: isDark ? const Color(0xFF223049) : const Color(0xFFE2E8F0),
        thickness: 1,
        space: 1,
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          minimumSize: const Size.fromHeight(50),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
          textStyle: const TextStyle(fontSize: 15.5, fontWeight: FontWeight.w700),
        ),
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: isDark ? const Color(0xFF0E1627) : Colors.white,
        border: OutlineInputBorder(
          borderRadius: BorderRadius.circular(12),
          borderSide: BorderSide(color: isDark ? const Color(0xFF223049) : const Color(0xFFCBD5E1)),
        ),
        enabledBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(12),
          borderSide: BorderSide(color: isDark ? const Color(0xFF223049) : const Color(0xFFCBD5E1)),
        ),
        focusedBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(12),
          borderSide: const BorderSide(color: Tone.brand, width: 1.8),
        ),
        contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 14),
      ),
      navigationBarTheme: NavigationBarThemeData(
        backgroundColor: scheme.surfaceContainer,
        indicatorColor: Tone.brand.withValues(alpha: isDark ? 0.24 : 0.12),
        surfaceTintColor: Colors.transparent,
        elevation: 0,
        height: 64,
        labelTextStyle: WidgetStatePropertyAll(
          TextStyle(fontSize: 11.5, fontWeight: FontWeight.w600, color: muted),
        ),
      ),
      extensions: [PremierColors(text: text, muted: muted, subtle: muted.withValues(alpha: 0.75))],
    );
  }

  static TextTheme _textTheme(Color text, Color muted) => TextTheme(
    displaySmall: TextStyle(
      color: text,
      fontSize: 34,
      fontWeight: FontWeight.w800,
      letterSpacing: -0.8,
    ),
    headlineSmall: TextStyle(
      color: text,
      fontSize: 22,
      fontWeight: FontWeight.w700,
      letterSpacing: -0.3,
    ),
    titleLarge: TextStyle(color: text, fontSize: 18, fontWeight: FontWeight.w700),
    titleMedium: TextStyle(color: text, fontSize: 15.5, fontWeight: FontWeight.w600),
    bodyLarge: TextStyle(color: text, fontSize: 15, height: 1.45),
    bodyMedium: TextStyle(color: muted, fontSize: 13.5, height: 1.45),
    bodySmall: TextStyle(color: muted, fontSize: 12.5, height: 1.4),
    labelLarge: TextStyle(color: text, fontSize: 13, fontWeight: FontWeight.w600),
    labelSmall: TextStyle(
      color: muted,
      fontSize: 11,
      fontWeight: FontWeight.w700,
      letterSpacing: 0.5,
    ),
  );
}

/// The few colours that are about meaning rather than about Material's roles.
class PremierColors extends ThemeExtension<PremierColors> {
  const PremierColors({required this.text, required this.muted, required this.subtle});

  final Color text;
  final Color muted;
  final Color subtle;

  static PremierColors of(BuildContext context) =>
      Theme.of(context).extension<PremierColors>() ??
      const PremierColors(text: Colors.black, muted: Colors.black54, subtle: Colors.black38);

  @override
  PremierColors copyWith({Color? text, Color? muted, Color? subtle}) => PremierColors(
    text: text ?? this.text,
    muted: muted ?? this.muted,
    subtle: subtle ?? this.subtle,
  );

  @override
  PremierColors lerp(PremierColors? other, double t) => other == null
      ? this
      : PremierColors(
          text: Color.lerp(text, other.text, t)!,
          muted: Color.lerp(muted, other.muted, t)!,
          subtle: Color.lerp(subtle, other.subtle, t)!,
        );
}
