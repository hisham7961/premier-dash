/// What the charts draw around the figures, as opposed to the figures themselves.
///
/// The tooltip is the only place a handset chart states an exact value: the axis is labelled
/// with buckets and the line is a shape, so a reader who wants the number taps a point. Both
/// chart widgets built `LineTouchTooltipData` without `getTooltipColor`, so fl_chart's own
/// default background applied — `const Color(0xFF607D8B).darken(15)`, one slate in both
/// themes — while the app painted the label with the theme's text colour. In the light theme,
/// which is what a phone shows in daylight, that measures 3.13:1, against the 4.5:1
/// docs/DESIGN_SYSTEM.md §8 requires of text in both themes.
///
/// The declared `--chart-tooltip-bg` / `--chart-tooltip-text` pair was used nowhere on the
/// handset. These tests read the colours off the widget the screen builds, not off the theme,
/// so passing the theme and then forgetting to use it still fails.
library;

import 'package:fl_chart/fl_chart.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/models/analysis.dart';
import 'package:premier_dashboard/ui/widgets/analysis.dart';
import 'package:premier_dashboard/ui/widgets/forecast.dart' show gridStep;
import 'package:premier_dashboard/ui/widgets/metrics.dart';
import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;

import 'dart:math' show pow;

double _luminance(Color colour) {
  double channel(double value) =>
      value <= 0.03928 ? value / 12.92 : pow((value + 0.055) / 1.055, 2.4).toDouble();

  return 0.2126 * channel(colour.r) + 0.7152 * channel(colour.g) + 0.0722 * channel(colour.b);
}

double _contrast(Color a, Color b) {
  final first = _luminance(a);
  final second = _luminance(b);
  final lighter = first > second ? first : second;
  final darker = first > second ? second : first;

  return (lighter + 0.05) / (darker + 0.05);
}

void main() {
  Future<LineChartData> trendIn(WidgetTester tester, ThemeData theme) async {
    await tester.pumpWidget(
      MaterialApp(
        theme: theme,
        locale: const Locale('en'),
        supportedLocales: const [Locale('ar'), Locale('en')],
        localizationsDelegates: const [
          Strings.delegate,
          ...GlobalMaterialLocalizations.delegates,
          GlobalWidgetsLocalizations.delegate,
        ],
        home: Scaffold(
          body: SizedBox(
            height: 300,
            child: TrendChart(
              points: const [
                {'bucket': '2026-12-01', 'value': '1000.000'},
                {'bucket': '2026-12-02', 'value': '1400.000'},
                {'bucket': '2026-12-03', 'value': '1200.000'},
              ],
              currency: 'KWD',
            ),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    return tester.widget<LineChart>(find.byType(LineChart)).data;
  }

  for (final dark in [false, true]) {
    final name = dark ? 'dark' : 'light';

    testWidgets('the trend tooltip is readable in the $name theme', (tester) async {
      final data = await trendIn(tester, dark ? AppTheme.dark() : AppTheme.light());
      final tooltip = data.lineTouchData.touchTooltipData;

      final background = tooltip.getTooltipColor(
        LineBarSpot(data.lineBarsData.first, 0, data.lineBarsData.first.spots.first),
      );

      final items = tooltip.getTooltipItems([
        LineBarSpot(data.lineBarsData.first, 0, data.lineBarsData.first.spots.first),
      ]);
      expect(items, hasLength(1));
      final text = items.first!.textStyle.color!;

      final ratio = _contrast(text, background);
      expect(
        ratio,
        greaterThanOrEqualTo(4.5),
        reason: '$name: the tooltip reads ${ratio.toStringAsFixed(2)}:1',
      );

      // And it is the declared pair, not something that merely happens to pass.
      final colours = (dark ? AppTheme.dark() : AppTheme.light()).extension<PremierColors>()!;
      expect(background, colours.chartTooltipBackground);
      expect(text, colours.chartTooltipText);

      // A white tooltip over a white card is only a tooltip if it has an edge.
      expect(tooltip.tooltipBorder.style, isNot(BorderStyle.none));
    });
  }

  test('the lines of a grid follow the whole of what is drawn, below nought as well', () {
    expect(gridStep(0, 900), 300);
    expect(gridStep(120, 900), 300);
    expect(gridStep(-1500000, -300000), 500000);
    expect(gridStep(-1499997, 3), 500000);
    expect(gridStep(0, 0), 1);
  });

  testWidgets('a figure that stays below nought is drawn over a handful of lines', (tester) async {
    await tester.pumpWidget(
      MaterialApp(
        theme: AppTheme.light(),
        locale: const Locale('en'),
        supportedLocales: const [Locale('ar'), Locale('en')],
        localizationsDelegates: const [
          Strings.delegate,
          ...GlobalMaterialLocalizations.delegates,
          GlobalWidgetsLocalizations.delegate,
        ],
        home: Scaffold(
          body: AnalysisSeries(
            result: AnalysisResult.from({
              'metrics': ['net_profit'],
              'rows': [
                for (final (month, value) in const [('01', '-1500000'), ('02', '-1200000')])
                  {
                    'bucket': '2026-$month-01',
                    'metrics': {
                      'net_profit': {'state': 'ok', 'value': value, 'currency': 'KWD'},
                    },
                  },
              ],
            }),
          ),
        ),
      ),
    );
    await tester.pump(const Duration(seconds: 1));
    final chart = tester.widget<LineChart>(find.byType(LineChart)).data;
    expect((chart.maxY - chart.minY) / chart.gridData.horizontalInterval!, inInclusiveRange(2, 5));
  });
}
