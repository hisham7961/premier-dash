/// The look, in one place, light and dark.
///
/// Mirrors the web dashboard's tokens so the two read as one product, and leans on the
/// platform where the platform has an opinion: a Cupertino page transition on iOS, the
/// system font on both, Material 3 shapes underneath.
library;

import 'package:material_ui/material_ui.dart';
import 'package:flutter/services.dart';

/// The two colours that do not belong to a theme.
///
/// The hero gradient is a dark indigo in the light theme and in the dark one, exactly as on
/// the web, so the pair it is built from is fixed. `brand` is also the seed `ColorScheme`
/// is grown from, which happens once per theme rather than per widget.
///
/// Everything that used to live here — positive, negative, warning, info — moved to
/// [PremierColors], because a semantic colour has to answer to the theme. Held as constants
/// they were a single value asked to be readable on #FFFFFF and on #0B1220 at once, and five
/// of those ten combinations measured below 4.5:1: a loss in the dark theme came out at
/// 3.60:1 and a brand-coloured label at 2.77:1.
class Tone {
  const Tone._();

  static const brand = Color(0xFF4F46E5);
  static const brandDeep = Color(0xFF3730A3);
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
      error: isDark ? const Color(0xFFF87171) : const Color(0xFFB91C1C),
      // On the brand of the dark theme, which is what its buttons are filled with: 5.4:1. The colour
      // that comes of the seed is 4.4:1 there.
      onPrimary: isDark ? const Color(0xFF1E1B4B) : null,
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
      extensions: [
        PremierColors(
          text: text,
          muted: muted,
          // The web's `--text-subtle`. Three quarters of `muted` came to 4.0:1 on a white card.
          subtle: isDark ? const Color(0xFF94A3B8) : const Color(0xFF647084),
          // The web's `--positive-text`, `--danger-text`, `--warning-text`, `--info-text`
          // and `--brand-500`, value for value. They are the readable member of each tone
          // rather than the vivid one, and they invert with the theme: #047857 on white is
          // 5.4:1 and on #111A2B is 2.1:1, so one constant cannot serve both.
          positive: isDark ? const Color(0xFF34D399) : const Color(0xFF047857),
          negative: isDark ? const Color(0xFFF87171) : const Color(0xFFB91C1C),
          warning: isDark ? const Color(0xFFFBBF24) : const Color(0xFFB45309),
          info: isDark ? const Color(0xFF38BDF8) : const Color(0xFF0369A1),
          brand: isDark ? const Color(0xFF818CF8) : const Color(0xFF4F46E5),
          // `--chart-tooltip-bg` and `--chart-tooltip-text`. Declared in the design system
          // and drawn by the web since it shipped; the handset passed neither, so fl_chart's
          // own theme-blind default — #526A76, the same slate in both themes — stood behind
          // the app's own text colour. In the light theme that measures 3.13:1, under the
          // 4.5:1 the design system requires in both themes, on the one surface that shows
          // an exact figure. These two pairs measure 17.7:1 and 14.7:1.
          chartTooltipBackground: isDark ? const Color(0xFF16203A) : const Color(0xFFFFFFFF),
          chartTooltipText: isDark ? const Color(0xFFF1F5F9) : const Color(0xFF111827),
          // `--heat-1` to `--heat-4`. The brand ramp is not monotonic in the dark theme, so the
          // steps are their own four values in each: one that is paler than the step below it
          // reads as fewer, which would be the wrong fact.
          heat: isDark
              ? const [Color(0xFF312E81), Color(0xFF4F46E5), Color(0xFF6366F1), Color(0xFFA5B4FC)]
              : const [Color(0xFFE0E7FF), Color(0xFFA5B4FC), Color(0xFF6366F1), Color(0xFF4338CA)],
        ),
      ],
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
  const PremierColors({
    required this.text,
    required this.muted,
    required this.subtle,
    required this.positive,
    required this.negative,
    required this.warning,
    required this.info,
    required this.brand,
    required this.chartTooltipBackground,
    required this.chartTooltipText,
    required this.heat,
  });

  final Color text;
  final Color muted;
  final Color subtle;

  /// A rise, a surplus, a target met.
  final Color positive;

  /// A fall, a shortfall, an overdue amount.
  final Color negative;

  /// Something that needs attention but is not yet wrong.
  final Color warning;

  /// A note about how a figure was arrived at.
  final Color info;

  /// The product's own indigo, at the step that stays readable on this theme's surface.
  final Color brand;

  /// Behind a chart's floating tooltip, and the text on it — `--chart-tooltip-bg` and
  /// `--chart-tooltip-text`. A tooltip is the only place a chart states an exact figure, so
  /// it is held to the same contrast as body text and not to whatever the chart library
  /// happens to default to.
  final Color chartTooltipBackground;
  final Color chartTooltipText;

  /// Behind a count or an amount in a grid, from few to many.
  final List<Color> heat;

  static PremierColors of(BuildContext context) =>
      Theme.of(context).extension<PremierColors>() ?? _fallback;

  /// Used only where a widget is built outside a [Theme], which in practice means a test
  /// that pumps a bare widget. Light-theme values, so such a test sees what a reader would.
  static const _fallback = PremierColors(
    text: Color(0xFF0F172A),
    muted: Color(0xFF475569),
    subtle: Color(0xFF647084),
    positive: Color(0xFF047857),
    negative: Color(0xFFB91C1C),
    warning: Color(0xFFB45309),
    info: Color(0xFF0369A1),
    brand: Color(0xFF4F46E5),
    chartTooltipBackground: Color(0xFFFFFFFF),
    chartTooltipText: Color(0xFF111827),
    heat: [Color(0xFFE0E7FF), Color(0xFFA5B4FC), Color(0xFF6366F1), Color(0xFF4338CA)],
  );

  @override
  PremierColors copyWith({
    Color? text,
    Color? muted,
    Color? subtle,
    Color? positive,
    Color? negative,
    Color? warning,
    Color? info,
    Color? brand,
    Color? chartTooltipBackground,
    Color? chartTooltipText,
    List<Color>? heat,
  }) => PremierColors(
    text: text ?? this.text,
    muted: muted ?? this.muted,
    subtle: subtle ?? this.subtle,
    positive: positive ?? this.positive,
    negative: negative ?? this.negative,
    warning: warning ?? this.warning,
    info: info ?? this.info,
    brand: brand ?? this.brand,
    chartTooltipBackground: chartTooltipBackground ?? this.chartTooltipBackground,
    chartTooltipText: chartTooltipText ?? this.chartTooltipText,
    heat: heat ?? this.heat,
  );

  @override
  PremierColors lerp(PremierColors? other, double t) => other == null
      ? this
      : PremierColors(
          text: Color.lerp(text, other.text, t)!,
          muted: Color.lerp(muted, other.muted, t)!,
          subtle: Color.lerp(subtle, other.subtle, t)!,
          positive: Color.lerp(positive, other.positive, t)!,
          negative: Color.lerp(negative, other.negative, t)!,
          warning: Color.lerp(warning, other.warning, t)!,
          info: Color.lerp(info, other.info, t)!,
          brand: Color.lerp(brand, other.brand, t)!,
          chartTooltipBackground: Color.lerp(
            chartTooltipBackground,
            other.chartTooltipBackground,
            t,
          )!,
          chartTooltipText: Color.lerp(chartTooltipText, other.chartTooltipText, t)!,
          heat: [for (final (step, color) in heat.indexed) Color.lerp(color, other.heat[step], t)!],
        );
}
