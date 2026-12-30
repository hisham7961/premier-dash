/// The look of the app: the tokens of `design/tokens.json` put into force, dark and light.
///
/// `tokens.dart` holds every size, space, corner, time and colour and is written by
/// `design/build.mjs`; nobody writes one of them by hand. This file only says which part of the
/// platform's own widgets takes which of them. A page asks for a colour with `context.shades`.
library;

import 'dart:math' as math;

import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';

import '../ui/kit/passage.dart';
import '../ui/kit/signs.dart';
import 'hues.dart';
import 'tokens.dart';

export 'hues.dart';
export 'tokens.dart';

/// Latin letters and every figure. It has no Arabic, which is drawn in [arabicFace].
const face = 'Geist';

/// Arabic letters.
const arabicFace = 'Alexandria';

/// What is asked, one after the other, for a letter [face] does not have.
const otherFaces = [arabicFace, 'SF Pro Text', 'Roboto', 'Noto Sans Arabic', 'Arial'];

/// Digits of one width, so that a column of figures stands still.
const tabular = [FontFeature.tabularFigures()];

/// The spring of the product: quick at first, no bounce. The same course as `spring` in the tokens.
class _Spring extends Curve {
  const _Spring();

  @override
  double transformInternal(double t) => (1 - (1 + 8 * t) * math.exp(-8 * t)) / 0.99698;
}

const Curve spring = _Spring();

/// The colours of the theme in force, carried by the theme.
class Look extends ThemeExtension<Look> {
  const Look(this.shades);

  final Shades shades;

  @override
  Look copyWith({Shades? shades}) => Look(shades ?? this.shades);

  @override
  Look lerp(Look? other, double t) {
    if (other == null) return this;
    final (a, b) = (shades, other.shades);
    Color mix(Color Function(Shades of) pick) => Color.lerp(pick(a), pick(b), t)!;

    return Look(
      Shades(
        page: mix((of) => of.page),
        tile: mix((of) => of.tile),
        up: mix((of) => of.up),
        floating: mix((of) => of.floating),
        line: mix((of) => of.line),
        trunk: mix((of) => of.trunk),
        onTrunk: mix((of) => of.onTrunk),
        edge: mix((of) => of.edge),
        body: mix((of) => of.body),
        text: mix((of) => of.text),
        text2: mix((of) => of.text2),
        text3: mix((of) => of.text3),
        bone: mix((of) => of.bone),
        onBone: mix((of) => of.onBone),
        signal: mix((of) => of.signal),
        onSignal: mix((of) => of.onSignal),
        signalInk: mix((of) => of.signalInk),
        inflow: mix((of) => of.inflow),
        outflow: mix((of) => of.outflow),
        third: mix((of) => of.third),
        fourth: mix((of) => of.fourth),
        good: mix((of) => of.good),
        watch: mix((of) => of.watch),
        critical: mix((of) => of.critical),
        scrim: mix((of) => of.scrim),
        accent: mix((of) => of.accent),
        onAccent: mix((of) => of.onAccent),
        accentInk: mix((of) => of.accentInk),
        now: mix((of) => of.now),
      ),
    );
  }
}

extension LookOf on BuildContext {
  Shades get shades => Theme.of(this).extension<Look>()?.shades ?? Shades.light;

  TextTheme get type => Theme.of(this).textTheme;
}

class AppTheme {
  const AppTheme._();

  static final ThemeData _light = _build(Brightness.light, Shades.light);
  static final ThemeData _dark = _build(Brightness.dark, Shades.dark);

  static ThemeData light() => _light;

  static ThemeData dark() => _dark;

  /// What a tile that leads is drawn in: graphite, in the light theme as well.
  static ThemeData ink(BuildContext context) =>
      Theme.of(context).brightness == Brightness.dark ? Theme.of(context) : _dark;

  static final _blocks = <HueStep, ThemeData>{};

  /// What stands on a block of colour: one ink on it, light or dark as the colour asks.
  static ThemeData block(HueStep of) => _blocks[of] ??= _build(
    ThemeData.estimateBrightnessForColor(of.on) == Brightness.light
        ? Brightness.dark
        : Brightness.light,
    shadesOn(of),
    Spectrum.on(of),
  );

  static ThemeData _build(Brightness brightness, Shades of, [Spectrum? hues]) {
    final type = _type(of);
    final scheme = ColorScheme(
      brightness: brightness,
      primary: of.bone,
      onPrimary: of.onBone,
      primaryContainer: of.up,
      onPrimaryContainer: of.text,
      secondary: of.text2,
      onSecondary: of.page,
      secondaryContainer: of.bone,
      onSecondaryContainer: of.onBone,
      tertiary: of.inflow,
      onTertiary: of.page,
      tertiaryContainer: of.up,
      onTertiaryContainer: of.text,
      error: of.critical,
      onError: of.page,
      errorContainer: of.up,
      onErrorContainer: of.critical,
      surface: of.page,
      onSurface: of.text,
      onSurfaceVariant: of.text2,
      surfaceContainerLowest: of.page,
      surfaceContainerLow: of.floating,
      surfaceContainer: of.tile,
      surfaceContainerHigh: of.floating,
      surfaceContainerHighest: of.up,
      surfaceDim: of.page,
      surfaceBright: of.tile,
      outline: of.edge,
      outlineVariant: of.line,
      shadow: const Color(0xFF000000),
      scrim: of.scrim,
      inverseSurface: of.bone,
      onInverseSurface: of.onBone,
      inversePrimary: of.onBone,
      surfaceTint: const Color(0x00000000),
    );

    const pill = StadiumBorder();
    final inner = RoundedRectangleBorder(borderRadius: BorderRadius.circular(Corner.inner));
    final tile = RoundedRectangleBorder(borderRadius: BorderRadius.circular(Corner.tile));
    const wide = EdgeInsets.symmetric(horizontal: Space.four + Space.one, vertical: Space.two);

    WidgetStateProperty<Color?> states(Color usual, {Color? chosen, Color? off}) =>
        WidgetStateProperty.resolveWith(
          (now) => now.contains(WidgetState.disabled)
              ? off ?? usual
              : now.contains(WidgetState.selected)
              ? chosen ?? usual
              : usual,
        );
    final touched = WidgetStateProperty.resolveWith<Color?>(
      (now) => now.contains(WidgetState.pressed)
          ? of.text.withValues(alpha: 0.10)
          : now.contains(WidgetState.focused)
          ? of.signalInk.withValues(alpha: 0.22)
          : now.contains(WidgetState.hovered)
          ? of.text.withValues(alpha: 0.05)
          : null,
    );
    // Where a person who works with keys stands.
    final ring = WidgetStateProperty.resolveWith<BorderSide?>(
      (now) => now.contains(WidgetState.focused) ? BorderSide(color: of.signalInk, width: 2) : null,
    );
    ButtonStyle button(Color ground, Color words, {Size least = const Size(48, 48)}) => ButtonStyle(
      minimumSize: WidgetStatePropertyAll(least),
      padding: const WidgetStatePropertyAll(wide),
      shape: const WidgetStatePropertyAll(pill),
      elevation: const WidgetStatePropertyAll(0),
      textStyle: WidgetStatePropertyAll(type.labelLarge?.copyWith(fontSize: TypeStep.two)),
      backgroundColor: states(ground, off: ground.a == 0 ? ground : of.up),
      foregroundColor: states(words, off: of.text3),
      overlayColor: touched,
      side: ring,
      animationDuration: Time.quick,
    );

    OutlineInputBorder edge(Color color, [double width = 1]) => OutlineInputBorder(
      borderRadius: BorderRadius.circular(Corner.inner),
      borderSide: BorderSide(color: color, width: width),
    );

    return ThemeData(
      useMaterial3: true,
      brightness: brightness,
      colorScheme: scheme,
      fontFamily: face,
      fontFamilyFallback: otherFaces,
      textTheme: type,
      // The page lies on the light its route paints (`kit/light.dart`), which a scaffold lets through.
      scaffoldBackgroundColor: const Color(0x00000000),
      canvasColor: of.floating,
      dividerColor: of.line,
      splashFactory: NoSplash.splashFactory,
      highlightColor: of.text.withValues(alpha: 0.06),
      hoverColor: of.text.withValues(alpha: 0.04),
      focusColor: of.signalInk.withValues(alpha: 0.18),
      pageTransitionsTheme: passages,
      iconTheme: IconThemeData(color: of.text2, size: 22),
      actionIconTheme: ActionIconThemeData(
        backButtonIconBuilder: (_) => const Icon(Signs.goBack),
        closeButtonIconBuilder: (_) => const Icon(Signs.close),
      ),
      appBarTheme: AppBarThemeData(
        backgroundColor: const Color(0x00000000),
        foregroundColor: of.text,
        surfaceTintColor: const Color(0x00000000),
        elevation: 0,
        scrolledUnderElevation: 0,
        centerTitle: false,
        toolbarHeight: 66,
        titleSpacing: Space.four,
        iconTheme: IconThemeData(color: of.text, size: 22),
        actionsIconTheme: IconThemeData(color: of.text, size: 22),
        titleTextStyle: type.titleLarge?.copyWith(
          fontSize: TypeStep.four,
          fontWeight: FontWeight.w700,
        ),
        systemOverlayStyle: brightness == Brightness.dark
            ? SystemUiOverlayStyle.light
            : SystemUiOverlayStyle.dark,
      ),
      cardTheme: CardThemeData(
        color: of.tile,
        surfaceTintColor: const Color(0x00000000),
        elevation: 0,
        margin: EdgeInsets.zero,
        clipBehavior: Clip.antiAlias,
        shape: tile,
      ),
      dividerTheme: DividerThemeData(color: of.line, thickness: 1, space: 1),
      filledButtonTheme: FilledButtonThemeData(
        style: button(of.bone, of.onBone, least: const Size.fromHeight(50)),
      ),
      elevatedButtonTheme: ElevatedButtonThemeData(style: button(of.up, of.text)),
      // A quiet ground says that it is a button; the line around it comes only for whoever works with keys.
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: button(of.tile, of.text).copyWith(
          side: WidgetStateProperty.resolveWith((now) => ring.resolve(now) ?? BorderSide.none),
        ),
      ),
      textButtonTheme: TextButtonThemeData(style: button(const Color(0x00000000), of.text)),
      iconButtonTheme: IconButtonThemeData(
        style: ButtonStyle(
          minimumSize: const WidgetStatePropertyAll(Size(44, 44)),
          iconSize: const WidgetStatePropertyAll(22),
          foregroundColor: states(of.text, off: of.text3),
          overlayColor: touched,
          side: ring,
        ),
      ),
      segmentedButtonTheme: SegmentedButtonThemeData(
        selectedIcon: const SizedBox.shrink(),
        style: ButtonStyle(
          minimumSize: const WidgetStatePropertyAll(Size(44, 44)),
          padding: const WidgetStatePropertyAll(EdgeInsets.symmetric(horizontal: Space.three)),
          shape: const WidgetStatePropertyAll(pill),
          side: const WidgetStatePropertyAll(BorderSide.none),
          textStyle: WidgetStatePropertyAll(type.labelLarge),
          backgroundColor: states(of.up, chosen: of.bone),
          foregroundColor: states(of.text2, chosen: of.onBone, off: of.text3),
          overlayColor: touched,
        ),
      ),
      chipTheme: ChipThemeData(
        color: states(of.tile, chosen: of.bone),
        labelStyle: type.labelLarge?.copyWith(
          color: WidgetStateColor.resolveWith(
            (now) => now.contains(WidgetState.selected)
                ? of.onBone
                : now.contains(WidgetState.disabled)
                ? of.text3
                : of.text,
          ),
        ),
        side: BorderSide.none,
        shape: pill,
        showCheckmark: false,
        elevation: 0,
        pressElevation: 0,
        padding: const EdgeInsets.symmetric(horizontal: Space.two, vertical: Space.two),
        iconTheme: IconThemeData(color: of.text2, size: 18),
        deleteIconColor: of.text2,
      ),
      inputDecorationTheme: InputDecorationThemeData(
        filled: true,
        fillColor: of.up,
        hintStyle: type.bodyLarge?.copyWith(color: of.text3),
        labelStyle: type.bodyLarge?.copyWith(color: of.text2),
        floatingLabelStyle: type.bodyLarge?.copyWith(color: of.text2),
        helperStyle: type.bodySmall,
        errorStyle: type.bodySmall?.copyWith(color: of.critical),
        helperMaxLines: 6,
        errorMaxLines: 6,
        prefixIconColor: of.text3,
        suffixIconColor: of.text2,
        border: edge(of.edge),
        enabledBorder: edge(of.edge),
        disabledBorder: edge(of.line),
        focusedBorder: edge(of.signalInk, 2),
        errorBorder: edge(of.critical),
        focusedErrorBorder: edge(of.critical, 2),
        contentPadding: const EdgeInsets.symmetric(horizontal: Space.four, vertical: Space.four),
      ),
      textSelectionTheme: TextSelectionThemeData(
        cursorColor: of.signalInk,
        selectionColor: of.signalInk.withValues(alpha: 0.32),
        selectionHandleColor: of.signalInk,
      ),
      listTileTheme: ListTileThemeData(
        iconColor: of.text2,
        textColor: of.text,
        titleTextStyle: type.bodyLarge,
        subtitleTextStyle: type.bodySmall,
        leadingAndTrailingTextStyle: type.bodySmall,
        selectedColor: of.onBone,
        selectedTileColor: of.bone,
        minTileHeight: 48,
        shape: inner,
      ),
      expansionTileTheme: ExpansionTileThemeData(
        iconColor: of.text2,
        collapsedIconColor: of.text2,
        textColor: of.text,
        collapsedTextColor: of.text,
        shape: const Border(),
        collapsedShape: const Border(),
        expansionAnimationStyle: const AnimationStyle(duration: Time.base, curve: spring),
      ),
      switchTheme: SwitchThemeData(
        thumbColor: states(of.text2, chosen: of.onBone, off: of.edge),
        trackColor: states(of.up, chosen: of.bone, off: of.up),
        trackOutlineColor: states(of.edge, chosen: of.bone, off: of.line),
        overlayColor: touched,
      ),
      checkboxTheme: CheckboxThemeData(
        fillColor: states(const Color(0x00000000), chosen: of.bone),
        checkColor: WidgetStatePropertyAll(of.onBone),
        overlayColor: touched,
        side: BorderSide(color: of.edge, width: 1.5),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(Corner.mark)),
      ),
      radioTheme: RadioThemeData(
        fillColor: states(of.edge, chosen: of.text),
        overlayColor: touched,
      ),
      sliderTheme: SliderThemeData(
        activeTrackColor: of.bone,
        inactiveTrackColor: of.body,
        thumbColor: of.bone,
        overlayColor: of.text.withValues(alpha: 0.10),
        valueIndicatorColor: of.bone,
        valueIndicatorTextStyle: type.labelLarge?.copyWith(color: of.onBone),
        activeTickMarkColor: of.onBone,
        inactiveTickMarkColor: of.edge,
      ),
      progressIndicatorTheme: ProgressIndicatorThemeData(
        color: of.text,
        linearTrackColor: of.body,
        refreshBackgroundColor: of.bone,
        linearMinHeight: 4,
        borderRadius: BorderRadius.circular(Corner.pill),
      ),
      dialogTheme: DialogThemeData(
        backgroundColor: of.floating,
        surfaceTintColor: const Color(0x00000000),
        barrierColor: of.scrim,
        elevation: 24,
        shadowColor: const Color(0x66000000),
        shape: tile,
        titleTextStyle: type.titleLarge,
        contentTextStyle: type.bodyLarge,
      ),
      bottomSheetTheme: BottomSheetThemeData(
        backgroundColor: of.floating,
        modalBackgroundColor: of.floating,
        modalBarrierColor: of.scrim,
        surfaceTintColor: const Color(0x00000000),
        elevation: 0,
        modalElevation: 0,
        dragHandleColor: of.edge,
        dragHandleSize: const Size(44, 5),
        clipBehavior: Clip.antiAlias,
        shape: const RoundedRectangleBorder(
          borderRadius: BorderRadius.vertical(top: Radius.circular(Corner.tile)),
        ),
      ),
      snackBarTheme: SnackBarThemeData(
        backgroundColor: of.bone,
        contentTextStyle: type.bodyLarge?.copyWith(color: of.onBone, fontWeight: FontWeight.w500),
        actionTextColor: of.onBone,
        closeIconColor: of.onBone,
        behavior: SnackBarBehavior.floating,
        elevation: 8,
        insetPadding: const EdgeInsets.fromLTRB(Space.three, 0, Space.three, Space.three),
        shape: tile,
      ),
      popupMenuTheme: PopupMenuThemeData(
        color: of.floating,
        surfaceTintColor: const Color(0x00000000),
        elevation: 12,
        shape: inner,
        textStyle: type.bodyLarge,
      ),
      menuTheme: MenuThemeData(
        style: MenuStyle(
          backgroundColor: WidgetStatePropertyAll(of.floating),
          surfaceTintColor: const WidgetStatePropertyAll(Color(0x00000000)),
          shape: WidgetStatePropertyAll(inner),
        ),
      ),
      tooltipTheme: TooltipThemeData(
        decoration: ShapeDecoration(color: of.bone, shape: inner),
        textStyle: type.bodySmall?.copyWith(color: of.onBone),
        padding: const EdgeInsets.symmetric(horizontal: Space.three, vertical: Space.two),
        waitDuration: const Duration(milliseconds: 400),
      ),
      tabBarTheme: TabBarThemeData(
        labelColor: of.onBone,
        unselectedLabelColor: of.text2,
        labelStyle: type.labelLarge,
        unselectedLabelStyle: type.labelLarge,
        indicator: ShapeDecoration(color: of.bone, shape: pill),
        indicatorSize: TabBarIndicatorSize.tab,
        dividerColor: const Color(0x00000000),
        overlayColor: touched,
      ),
      floatingActionButtonTheme: FloatingActionButtonThemeData(
        backgroundColor: of.bone,
        foregroundColor: of.onBone,
        elevation: 8,
        highlightElevation: 8,
        shape: pill,
        extendedTextStyle: type.labelLarge?.copyWith(color: of.onBone),
      ),
      datePickerTheme: DatePickerThemeData(
        backgroundColor: of.floating,
        surfaceTintColor: const Color(0x00000000),
        shape: tile,
        rangePickerBackgroundColor: of.page,
        rangeSelectionBackgroundColor: of.up,
        // What the day is for reads like the head of a sheet, over the day itself; the month under it has no rule.
        headerBackgroundColor: of.floating,
        headerForegroundColor: of.text,
        headerHelpStyle: type.titleMedium,
        headerHeadlineStyle: type.headlineMedium?.copyWith(fontSize: TypeStep.four),
        dividerColor: const Color(0x00000000),
        weekdayStyle: type.bodySmall?.copyWith(color: of.text2),
        dayStyle: type.bodyMedium,
        // The day that is taken is bone, as every choice of the app; today has a ring of its own ink.
        dayBackgroundColor: WidgetStateProperty.resolveWith(
          (states) => states.contains(WidgetState.selected) ? of.bone : null,
        ),
        dayForegroundColor: WidgetStateProperty.resolveWith(
          (states) => states.contains(WidgetState.selected)
              ? of.onBone
              : states.contains(WidgetState.disabled)
              ? of.text3
              : of.text,
        ),
        todayBackgroundColor: WidgetStateProperty.resolveWith(
          (states) => states.contains(WidgetState.selected) ? of.bone : null,
        ),
        todayForegroundColor: WidgetStateProperty.resolveWith(
          (states) => states.contains(WidgetState.selected) ? of.onBone : of.signalInk,
        ),
        todayBorder: BorderSide(color: of.signalInk),
        yearBackgroundColor: WidgetStateProperty.resolveWith(
          (states) => states.contains(WidgetState.selected) ? of.bone : null,
        ),
        yearForegroundColor: WidgetStateProperty.resolveWith(
          (states) => states.contains(WidgetState.selected) ? of.onBone : of.text,
        ),
        // Lower than the band they stand in, so that they keep clear of the edge of the dialog; the touch stays as high.
        cancelButtonStyle: TextButton.styleFrom(
          foregroundColor: of.text2,
          minimumSize: const Size(0, 40),
        ),
        confirmButtonStyle: FilledButton.styleFrom(
          backgroundColor: of.bone,
          foregroundColor: of.onBone,
          shape: pill,
          minimumSize: const Size(0, 40),
          padding: const EdgeInsets.symmetric(horizontal: Space.five),
        ),
      ),
      timePickerTheme: TimePickerThemeData(
        backgroundColor: of.floating,
        dialBackgroundColor: of.up,
        shape: tile,
      ),
      badgeTheme: BadgeThemeData(backgroundColor: of.text, textColor: of.page),
      scrollbarTheme: ScrollbarThemeData(
        thumbColor: WidgetStatePropertyAll(of.edge.withValues(alpha: 0.6)),
        radius: const Radius.circular(Corner.pill),
        thickness: const WidgetStatePropertyAll(3),
      ),
      extensions: [
        Look(of),
        hues ?? (brightness == Brightness.dark ? Spectrum.dark : Spectrum.light),
        PremierColors.from(of),
      ],
    );
  }

  /// Eight sizes and three weights: 700 for a figure that leads and a heading, 600 for a name, 400 to read. Large type
  /// is set tight, as the figures of the web are.
  static TextTheme _type(Shades of) {
    TextStyle set(
      double size,
      FontWeight weight,
      double height, {
      Color? color,
      double tight = 0,
    }) => TextStyle(
      fontFamily: face,
      fontFamilyFallback: otherFaces,
      color: color ?? of.text,
      fontSize: size,
      fontWeight: weight,
      height: height,
      letterSpacing: tight * size,
      fontFeatures: tabular,
      leadingDistribution: TextLeadingDistribution.even,
    );

    return TextTheme(
      displayLarge: set(TypeStep.seven, FontWeight.w700, 1, tight: -0.05),
      displayMedium: set(TypeStep.six, FontWeight.w700, 1.05, tight: -0.045),
      displaySmall: set(TypeStep.six, FontWeight.w700, 1.05, tight: -0.045),
      headlineLarge: set(TypeStep.five, FontWeight.w700, 1.2, tight: -0.035),
      headlineMedium: set(TypeStep.five, FontWeight.w700, 1.2, tight: -0.035),
      headlineSmall: set(TypeStep.four, FontWeight.w700, 1.35, tight: -0.01),
      titleLarge: set(TypeStep.four, FontWeight.w700, 1.35, tight: -0.01),
      titleMedium: set(TypeStep.three, FontWeight.w600, 1.35),
      titleSmall: set(TypeStep.two, FontWeight.w600, 1.4),
      bodyLarge: set(TypeStep.two, FontWeight.w400, 1.5),
      bodyMedium: set(TypeStep.one, FontWeight.w400, 1.6, color: of.text2),
      bodySmall: set(TypeStep.zero, FontWeight.w400, 1.55, color: of.text2),
      labelLarge: set(TypeStep.one, FontWeight.w600, 1.35),
      labelMedium: set(TypeStep.zero, FontWeight.w600, 1.35),
      labelSmall: set(TypeStep.zero, FontWeight.w500, 1.35, color: of.text2),
    );
  }
}

/// The colours by the meaning a page gives them, each one of the [Shades].
///
/// The names the pages were written with. New work asks for `context.shades`.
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

  PremierColors.from(Shades of)
    : this(
        text: of.text,
        muted: of.text2,
        subtle: of.text3,
        positive: of.good,
        negative: of.critical,
        warning: of.watch,
        // The usual state has no colour.
        info: of.text2,
        brand: of.bone,
        chartTooltipBackground: of.bone,
        chartTooltipText: of.onBone,
        heat: [
          for (final much in const [0.12, 0.3, 0.6, 0.94]) Color.lerp(of.tile, of.third, much)!,
        ],
      );

  final Color text;
  final Color muted;
  final Color subtle;

  /// A state that is well.
  final Color positive;

  /// A state that harms if it is left.
  final Color negative;

  /// Something that needs attention but is not yet wrong.
  final Color warning;

  /// A state that is usual, told without a colour.
  final Color info;

  /// The chosen thing: bone, or graphite in the light theme.
  final Color brand;

  /// Behind the figure under a finger, and that figure.
  final Color chartTooltipBackground;
  final Color chartTooltipText;

  /// Behind a count or an amount in a grid, from few to many.
  final List<Color> heat;

  static PremierColors of(BuildContext context) =>
      Theme.of(context).extension<PremierColors>() ?? _outside;

  /// Outside a theme of ours, which is a test that draws one part alone.
  static final _outside = PremierColors.from(Shades.light);

  @override
  PremierColors copyWith() => this;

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
