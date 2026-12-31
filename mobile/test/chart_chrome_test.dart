/// What stands around the figures of a drawing, as opposed to the figures themselves.
///
/// The line over a drawing is the only place a handset states an exact value of it: along the axis stand days,
/// and a column is a shape. So that line is read off what the page really paints, in both themes, against the
/// 4.5:1 that is required of text. And every drawing keeps nothing on it, for a column is as long as its
/// amount and not as long as its distance from another one.
library;

import 'dart:math' show pow;

import 'package:cupertino_ui/cupertino_ui.dart' show GlobalCupertinoLocalizations;
import 'package:flutter/rendering.dart' show RenderParagraph;
import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/analysis.dart';
import 'package:premier_dashboard/ui/kit/kit.dart';
import 'package:premier_dashboard/ui/widgets/analysis.dart';
import 'package:premier_dashboard/ui/widgets/metrics.dart';

import 'fonts.dart';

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

Widget _page(ThemeData theme, Widget child) => MaterialApp(
  theme: theme,
  locale: const Locale('en'),
  supportedLocales: const [Locale('ar'), Locale('en')],
  localizationsDelegates: const [
    Strings.delegate,
    GlobalMaterialLocalizations.delegate,
    GlobalWidgetsLocalizations.delegate,
    GlobalCupertinoLocalizations.delegate,
  ],
  home: Scaffold(body: Tile(child: child)),
);

/// The boxes of the columns, as they are painted.
List<Rect> _columns(WidgetTester tester) {
  final drawn = tester.widget<CustomPaint>(
    find.descendant(of: find.byType(Finger), matching: find.byType(CustomPaint)).first,
  );
  final canvas = TestRecordingCanvas();
  drawn.painter!.paint(canvas, tester.getSize(find.byWidget(drawn)));

  return [
    for (final one in canvas.invocations)
      if (one.invocation.memberName == #drawRRect)
        (one.invocation.positionalArguments.first as RRect).outerRect,
  ];
}

void main() {
  setUpAll(loadTestFonts);

  for (final isDark in [false, true]) {
    final name = isDark ? 'dark' : 'light';

    testWidgets('the amount under the finger is readable in the $name theme', (tester) async {
      await tester.pumpWidget(
        _page(
          isDark ? AppTheme.dark() : AppTheme.light(),
          const TrendChart(
            points: [
              {'bucket': '2026-12-01', 'value': '1000.000'},
              {'bucket': '2026-12-02', 'value': '1400.000'},
              {'bucket': '2026-12-03', 'value': '1200.000'},
            ],
            currency: 'KWD',
          ),
        ),
      );
      await tester.pump();
      final box = tester.getRect(find.byType(Finger));
      await tester.tapAt(box.center);
      await tester.pumpAndSettle();

      final readout = find.byType(Readout);
      expect(find.descendant(of: readout, matching: find.textContaining('1,400')), findsOneWidget);

      final context = tester.element(readout);
      final ground = context.shades.tile;
      var texts = 0;
      for (final line in tester.renderObjectList<RenderParagraph>(
        find.descendant(of: readout, matching: find.byType(RichText)),
      )) {
        line.text.visitChildren((span) {
          final colour = span.style?.color ?? line.text.style?.color;
          if (span is TextSpan && (span.text ?? '').trim().isNotEmpty && colour != null) {
            texts++;
            final ratio = _contrast(Color.alphaBlend(colour, ground), ground);
            expect(
              ratio,
              greaterThanOrEqualTo(4.5),
              reason: '$name: "${span.text}" reads ${ratio.toStringAsFixed(2)}:1',
            );
          }

          return true;
        });
      }
      expect(texts, greaterThanOrEqualTo(2));
    });
  }

  testWidgets('amounts above nought are measured from nought', (tester) async {
    await tester.pumpWidget(
      _page(
        AppTheme.light(),
        const TrendChart(
          points: [
            {'bucket': '2026-12-01', 'value': '1000.000'},
            {'bucket': '2026-12-02', 'value': '1100.000'},
            {'bucket': '2026-12-03', 'value': '1050.000'},
          ],
          currency: 'KWD',
        ),
      ),
    );
    await tester.pump(const Duration(seconds: 1));

    // The figure over the chosen one stands on a plate of its own, which is as high as a line of text.
    final columns = [
      for (final box in _columns(tester))
        if (box.height > 24) box,
    ]..sort((a, b) => a.left.compareTo(b.left));
    expect(columns, hasLength(3));
    final [first, second, third] = columns;
    expect(second.height / first.height, moreOrLessEquals(1.1, epsilon: 0.001));
    expect(third.height / first.height, moreOrLessEquals(1.05, epsilon: 0.001));

    // And nought is on the drawing: columns that run out under it would keep their proportions.
    final drawn = find.descendant(of: find.byType(Finger), matching: find.byType(CustomPaint));
    expect(
      columns.map((box) => box.bottom),
      everyElement(lessThan(tester.getSize(drawn.first).height)),
    );
  });

  testWidgets('amounts below nought are measured from nought', (tester) async {
    await tester.pumpWidget(
      _page(
        AppTheme.light(),
        AnalysisSeries(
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
    );
    await tester.pump(const Duration(seconds: 1));

    final heights = {for (final box in _columns(tester)) box.left.round(): box.height};
    expect(heights, hasLength(2));
    final [first, second] = heights.values.toList();
    expect(second / first, moreOrLessEquals(1200000 / 1500000, epsilon: 0.03));
  });
}
