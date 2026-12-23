/// The handset and the browser use one palette.
///
/// §43 asks that the two surfaces read as one product, and a colour is where that claim is
/// easiest to make and hardest to keep. It had already failed once: `Tone` called itself a
/// mirror of the web's tokens in its own doc comment while shipping a third set — #059669 for
/// a gain where the web drew #047857, #DC2626 for a loss where the web drew #B91C1C — and,
/// being constants, those values could not invert for the dark theme. Five of the ten
/// tone-and-theme combinations measured below 4.5:1 on the surface behind them.
///
/// Nothing noticed, because nothing was looking. This is the thing that looks: the stylesheet
/// is the source, read from disk, and every semantic colour the app builds is checked against
/// it in both themes. A value changed on one surface and not the other fails here.
library;

import 'dart:io';
import 'dart:math' show pow;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/theme/app_theme.dart';

/// The web's stylesheet, from the repository this package sits in.
File get stylesheet {
  for (final path in ['../backend/resources/css/app.css', 'backend/resources/css/app.css']) {
    final file = File(path);
    if (file.existsSync()) return file;
  }

  throw StateError('app.css not found from ${Directory.current.path}');
}

/// The custom properties one theme declares, as `{ '--name': Color }`.
Map<String, Color> tokensOf({required bool dark}) {
  final css = stylesheet.readAsStringSync();
  final head = dark ? r":root\[data-theme='dark'\]" : ':root';
  final blocks = RegExp('^$head\\s*\\{([^}]*)\\}', multiLine: true).allMatches(css);
  expect(blocks, isNotEmpty, reason: 'no ${dark ? 'dark' : 'light'} block in app.css');

  final out = <String, Color>{};
  for (final block in blocks) {
    for (final line in RegExp(
      r'(--[a-z0-9-]+)\s*:\s*#([0-9a-fA-F]{6})\s*;',
    ).allMatches(block.group(1)!)) {
      out[line.group(1)!] = Color(0xFF000000 | int.parse(line.group(2)!, radix: 16));
    }
  }

  return out;
}

/// The semantic set the app builds for one theme.
PremierColors coloursOf({required bool dark}) {
  final theme = dark ? AppTheme.dark() : AppTheme.light();
  final colours = theme.extension<PremierColors>();
  expect(colours, isNotNull, reason: 'the theme carries no PremierColors');

  return colours!;
}

/// Which web token each handset colour has to equal, per theme.
///
/// `brand` is asymmetric on purpose. The brand ramp is not monotonic in lightness across the
/// themes, so the step that stays readable is 600 on white and 500 on #0B1120; this is the
/// same pair the web's charts take for their first series.
const _mapping = {
  'positive': ('--positive-text', '--positive-text'),
  'negative': ('--danger-text', '--danger-text'),
  'warning': ('--warning-text', '--warning-text'),
  'info': ('--info-text', '--info-text'),
  'brand': ('--brand-600', '--brand-500'),
  'subtle': ('--text-subtle', '--text-subtle'),
  // The chart tooltip, which the handset did not draw from these at all: fl_chart's own
  // default stood behind the app's text colour and measured 3.13:1 in the light theme.
  'chartTooltipBackground': ('--chart-tooltip-bg', '--chart-tooltip-bg'),
  'chartTooltipText': ('--chart-tooltip-text', '--chart-tooltip-text'),
};

Color _pick(PremierColors colours, String name) => switch (name) {
  'positive' => colours.positive,
  'negative' => colours.negative,
  'warning' => colours.warning,
  'info' => colours.info,
  'brand' => colours.brand,
  'subtle' => colours.subtle,
  'chartTooltipBackground' => colours.chartTooltipBackground,
  'chartTooltipText' => colours.chartTooltipText,
  _ => throw ArgumentError(name),
};

void main() {
  test('the stylesheet is where this test thinks it is', () {
    expect(stylesheet.existsSync(), isTrue);
    expect(tokensOf(dark: false).length, greaterThan(30));
    expect(tokensOf(dark: true).length, greaterThan(10));
  });

  for (final dark in [false, true]) {
    final theme = dark ? 'dark' : 'light';

    test('every semantic tone matches the web stylesheet in the $theme theme', () {
      final tokens = tokensOf(dark: dark);
      final colours = coloursOf(dark: dark);

      _mapping.forEach((name, pair) {
        final token = dark ? pair.$2 : pair.$1;
        final want = tokens[token];
        expect(want, isNotNull, reason: '$token is not declared for the $theme theme');
        expect(
          _pick(colours, name),
          want,
          reason:
              '$theme: the app draws $name as ${_pick(colours, name)}, app.css says $token is $want',
        );
      });
    });
  }

  test('no semantic tone is the same in both themes', () {
    final light = coloursOf(dark: false);
    final dark = coloursOf(dark: true);

    for (final name in _mapping.keys) {
      expect(
        _pick(light, name),
        isNot(_pick(dark, name)),
        reason: '$name does not invert, which is how the old constants failed 4.5:1',
      );
    }
  });

  test('every semantic tone clears 4.5:1 on the surface it is drawn on', () {
    // The failure this whole change is about. A tone is a word or a figure far more often
    // than it is a fill, so AA for normal text is the bar, not the 3:1 a graphic gets.
    //
    // The chart tooltip pair is excluded here and measured in the test below instead: one of
    // the two *is* a surface, and neither is ever drawn on a card.
    for (final dark in [false, true]) {
      final theme = dark ? AppTheme.dark() : AppTheme.light();
      final colours = coloursOf(dark: dark);
      final behind = theme.colorScheme.surfaceContainer;

      for (final name in _mapping.keys) {
        if (name.startsWith('chartTooltip')) continue;

        final ratio = _contrast(_pick(colours, name), behind);
        expect(
          ratio,
          greaterThanOrEqualTo(4.5),
          reason:
              '${dark ? 'dark' : 'light'}: $name measures ${ratio.toStringAsFixed(2)}:1 on the card behind it',
        );
      }
    }
  });

  test('a chart tooltip clears 4.5:1 on itself, in both themes', () {
    // A tooltip is the only place a chart states an exact figure, and until this pair existed
    // the handset passed no background at all: fl_chart defaulted to #526A76 in both themes
    // while the app painted the label with the theme's own text colour, which measures
    // 3.13:1 in the light theme — below the 4.5:1 docs/DESIGN_SYSTEM.md §8 requires of text
    // in both themes. The dark theme passed at 4.86:1 only because the text happened to be
    // light.
    for (final dark in [false, true]) {
      final colours = coloursOf(dark: dark);
      final ratio = _contrast(colours.chartTooltipText, colours.chartTooltipBackground);

      expect(
        ratio,
        greaterThanOrEqualTo(4.5),
        reason:
            '${dark ? 'dark' : 'light'}: the tooltip reads ${ratio.toStringAsFixed(2)}:1 on itself',
      );
    }
  });

  test('the calendar heat ramp is the stylesheet ramp, and ascends', () {
    for (final dark in [false, true]) {
      final tokens = tokensOf(dark: dark);
      final ramp = [for (var step = 1; step <= 4; step++) tokens['--heat-$step']];
      expect(ramp, everyElement(isNotNull), reason: 'the stylesheet is missing a heat step');
      expect(coloursOf(dark: dark).heat, ramp, reason: 'the app shades a count in its own colours');

      // Ascending in its own theme's terms: against the background behind it, each step must
      // read as busier than the one below. A ramp that dips says a busy day was a quiet one.
      final behind = (dark ? AppTheme.dark() : AppTheme.light()).colorScheme.surfaceContainer;
      final distances = [for (final step in ramp) _contrast(step!, behind)];
      for (var at = 1; at < distances.length; at++) {
        expect(
          distances[at],
          greaterThan(distances[at - 1]),
          reason:
              '${dark ? 'dark' : 'light'}: heat step ${at + 1} is no further from the page than step $at',
        );
      }
    }
  });

  test('a count printed on a heat step reads at 4.5:1', () {
    // The register's grid shades with the first, the second and the last step, and prints the
    // count in the page's text colour on the first two and in its surface colour on the last.
    for (final dark in [false, true]) {
      final colours = coloursOf(dark: dark);
      final surface = (dark ? AppTheme.dark() : AppTheme.light()).colorScheme.surfaceContainer;

      for (final (step, ink) in [(0, colours.text), (1, colours.text), (3, surface)]) {
        expect(
          _contrast(ink, colours.heat[step]),
          greaterThanOrEqualTo(4.5),
          reason: '${dark ? 'dark' : 'light'}: the count on heat step ${step + 1}',
        );
      }
    }
  });
}

double _luminance(Color colour) {
  double channel(double value) =>
      value <= 0.03928 ? value / 12.92 : pow((value + 0.055) / 1.055, 2.4).toDouble();

  return 0.2126 * channel(colour.r) + 0.7152 * channel(colour.g) + 0.0722 * channel(colour.b);
}

double _contrast(Color a, Color b) {
  final first = _luminance(a);
  final second = _luminance(b);

  return ((first > second ? first : second) + 0.05) / ((first > second ? second : first) + 0.05);
}
