/// What a change badge prints on a phone, and what colour it gives it.
///
/// Both answers used to be the handset's own, and both were wrong in a way a browser was not.
///
/// The unit: every movement was printed behind a `%`, so a gross margin going from 40% to 50%
/// read as "+25%" — true of the number, false of the business. The server now sends the movement
/// of a percentage metric as points and withholds the percentage, so the badge has to read
/// whichever channel arrived or it prints "not available" over a real ten-point rise.
///
/// The colour: `ranking.dart` decided by `info?.id == 'return_rate' || info?.id ==
/// 'returned_value'` while the registry declares seven metrics lower-is-better. A rise in
/// discounts given was green on a phone and red on the same screen in a browser, which is the
/// worse of the two failures — the reader cannot tell which client is lying.
library;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/metric.dart';
import 'package:premier_dashboard/theme/app_theme.dart';

import 'package:premier_dashboard/ui/widgets/primitives.dart';

Widget host(Widget child, {String locale = 'ar'}) => MaterialApp(
  theme: AppTheme.light(),
  locale: Locale(locale),
  supportedLocales: const [Locale('ar'), Locale('en')],
  localizationsDelegates: const [Strings.delegate, ...GlobalMaterialLocalizations.delegates],
  home: Scaffold(body: Center(child: child)),
);

Future<void> pump(WidgetTester tester, Widget child, {String locale = 'ar'}) async {
  await tester.pumpWidget(host(child, locale: locale));
  await tester.pump();
}

/// The theme's colour of a movement that is unwelcome, read from the tree the test actually pumped.
///
/// Read rather than written down: the semantic tones invert with the theme — a loss is
/// #B91C1C on white and #F87171 on #111A2B, because one constant cannot clear 4.5:1 on both
/// — so a test that pinned a hex would assert the light theme and call it the rule.
Color negativeOf(WidgetTester tester) =>
    tester.element(find.byType(ChangeBadge).first).shades.outflow;

/// Whatever the badge ended up painting, as one plain string.
String painted(WidgetTester tester) {
  final rich = find.descendant(of: find.byType(ChangeBadge), matching: find.byType(RichText));
  return tester.widget<RichText>(rich.first).text.toPlainText();
}

Map<String, dynamic> ok(String value) => {'state': 'ok', 'value': value};

Map<String, dynamic> withheld(String reason) => {
  'state': 'unavailable',
  'value': null,
  'reason': reason,
};

void main() {
  group('MetricSeries', () {
    test('a relative movement is read from the percentage channel', () {
      final series = MetricSeries.from({
        'percent': ok('25.00'),
        'points': withheld('measured_in_points'),
        'direction': 'up',
      });

      expect(series.movedInPoints, isFalse);
      expect(series.movement?.decimal?.toString(), '25.00');
    });

    test('a percentage metric moves in points, and that is the channel read', () {
      final series = MetricSeries.from({
        'percent': withheld('measured_in_points'),
        'points': ok('10'),
        'direction': 'up',
      });

      expect(series.movedInPoints, isTrue);
      expect(series.movement?.decimal?.toString(), '10');
    });

    test('a movement with neither channel filled is no movement at all', () {
      final series = MetricSeries.from({
        'percent': withheld('new_activity'),
        'points': withheld('measured_in_points'),
      });

      expect(series.movement, isNull);
      expect(series.movedInPoints, isFalse);
    });

    test('a payload from before the points channel existed still reads', () {
      // The headline blocks send `percent` alone, with no `points` key at all. Every screen fed
      // by them has to keep working unchanged.
      final series = MetricSeries.from({'percent': ok('-4.55'), 'direction': 'down'});

      expect(series.points.isAvailable, isFalse);
      expect(series.movement?.decimal?.toString(), '-4.55');
      expect(series.favourable, isNull);
    });

    test('the registry\'s verdict is carried, and absence is not false', () {
      expect(MetricSeries.from({'percent': ok('1'), 'favourable': false}).favourable, isFalse);
      expect(MetricSeries.from({'percent': ok('1'), 'favourable': true}).favourable, isTrue);
      expect(MetricSeries.from({'percent': ok('1')}).favourable, isNull);
    });
  });

  group('ChangeBadge', () {
    const relative = Metric(state: MetricState.ok, raw: '25.00');
    const points = Metric(state: MetricState.ok, raw: '10');
    const fallingPoints = Metric(state: MetricState.ok, raw: '-8.5');
    const inPoints = Metric(state: MetricState.unavailable, reason: 'measured_in_points');

    testWidgets('a relative movement keeps its per-cent sign', (tester) async {
      await pump(tester, const ChangeBadge(relative, direction: 'up'));

      expect(painted(tester), '▲ +25.00%');
    });

    testWidgets('a percentage metric is drawn in points, not behind a per-cent sign', (
      tester,
    ) async {
      await pump(tester, const ChangeBadge(inPoints, points: points, direction: 'up'));

      // The defect: this said "+25.00%" for a margin that had risen ten points, and after the
      // server stopped sending a percentage it would have said "not available" instead.
      expect(painted(tester), '▲ +10.00 نقطة');
      expect(painted(tester), isNot(contains('%')));
    });

    testWidgets('points are written in English too', (tester) async {
      await pump(
        tester,
        const ChangeBadge(inPoints, points: points, direction: 'up'),
        locale: 'en',
      );

      expect(painted(tester), '▲ +10.00 pts');
    });

    testWidgets('a fall in points keeps its arrow and its sign', (tester) async {
      await pump(tester, const ChangeBadge(inPoints, points: fallingPoints, direction: 'down'));

      expect(painted(tester), '▼ −8.50 نقطة');
    });

    testWidgets('the whole badge is one run pinned left to right', (tester) async {
      // The reason the unit rides inside the run: split into neighbours, Arabic reorders them
      // and "▼ −8.5 نقطة" comes out with the sign on the wrong end of the digits.
      await pump(tester, const ChangeBadge(inPoints, points: fallingPoints, direction: 'down'));

      final text = tester.widget<Text>(find.byType(Text).first);
      expect(text.textDirection, TextDirection.ltr);
    });

    testWidgets('neither channel available still says so', (tester) async {
      await pump(tester, const ChangeBadge(inPoints, direction: 'up'));

      expect(find.text('غير متاح'), findsOneWidget);
    });

    testWidgets('a rise the server calls unwelcome is not drawn as a gain', (tester) async {
      await pump(tester, const ChangeBadge(relative, direction: 'up', favourable: false));

      final style = tester.widget<Text>(find.byType(Text).first).style;
      expect(style?.color, negativeOf(tester));
    });

    testWidgets('a fall the server calls welcome is drawn as a gain', (tester) async {
      await pump(tester, const ChangeBadge(relative, direction: 'down', favourable: true));

      final style = tester.widget<Text>(find.byType(Text).first).style;
      expect(style?.color, isNot(negativeOf(tester)));
    });

    testWidgets('a verdict of false is not confused with no verdict', (tester) async {
      // Every caller that passes no verdict must look exactly as it did. `favourable` is nullable
      // precisely so that "not stated" and "bad news" cannot be the same value.
      await pump(tester, const ChangeBadge(relative, direction: 'up'));
      final plain = tester.widget<Text>(find.byType(Text).first).style?.color;

      await pump(tester, const ChangeBadge(relative, direction: 'up', favourable: true));
      expect(tester.widget<Text>(find.byType(Text).first).style?.color, plain);
    });

    testWidgets('a movement nobody judges is told without a colour', (tester) async {
      await pump(tester, const ChangeBadge(relative, direction: 'up', unjudged: true));
      final muted = PremierColors.of(tester.element(find.byType(ChangeBadge).first)).muted;

      expect(tester.widget<Text>(find.byType(Text).first).style?.color, muted);
    });

    testWidgets('a flat movement takes no verdict colour either way', (tester) async {
      const flat = Metric(state: MetricState.ok, raw: '0');
      await pump(tester, const ChangeBadge(flat, direction: 'flat', favourable: false));

      final style = tester.widget<Text>(find.byType(Text).first).style;
      expect(style?.color, isNot(negativeOf(tester)));
    });
  });
}
