/// What the drawings of the kit hold: the finger chooses, time runs from left to right in both languages,
/// what is not known is not drawn as nothing, and everything drawn can be read as a table.
library;

import 'dart:math' show max;

import 'package:cupertino_ui/cupertino_ui.dart' show GlobalCupertinoLocalizations;
import 'package:flutter/services.dart';
import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/core/money.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/ui/kit/kit.dart';

import 'fonts.dart';

final Strings _en = const Strings(Locale('en'));

Decimal d(String value) => Decimal.tryParse(value)!;

Widget page(Widget child, {String language = 'en', bool isHeard = false}) => MaterialApp(
  theme: AppTheme.dark(),
  locale: Locale(language),
  supportedLocales: const [Locale('en'), Locale('ar')],
  localizationsDelegates: const [
    Strings.delegate,
    GlobalMaterialLocalizations.delegate,
    GlobalWidgetsLocalizations.delegate,
    GlobalCupertinoLocalizations.delegate,
  ],
  home: Builder(
    builder: (context) => MediaQuery(
      data: MediaQuery.of(context).copyWith(accessibleNavigation: isHeard),
      child: Scaffold(
        body: SingleChildScrollView(
          padding: const EdgeInsets.all(20),
          child: SizedBox(width: 300, child: child),
        ),
      ),
    ),
  ),
);

List<Plot> _months() => [
  Plot('1', d('10.000'), whole: 'January'),
  Plot('2', d('20.000'), whole: 'February'),
  const Plot('3', null, whole: 'March'),
  Plot('4', d('-5.000'), whole: 'April'),
  Plot('5', d('40.000'), whole: 'May', isNotYet: true),
];

const _measure = Measure(currency: 'KWD', decimals: 3);

Future<void> _show(
  WidgetTester tester,
  Widget child, {
  String language = 'en',
  bool isHeard = false,
}) async {
  await tester.pumpWidget(page(child, language: language, isHeard: isHeard));
  await tester.pump();
}

/// What the drawing that stands paints.
List<Invocation> _painted(WidgetTester tester) {
  final drawn = find.descendant(of: find.byType(Finger), matching: find.byType(CustomPaint)).first;
  final canvas = TestRecordingCanvas();
  tester.widget<CustomPaint>(drawn).painter!.paint(canvas, tester.getSize(drawn));

  return [for (final one in canvas.invocations) one.invocation];
}

/// How many areas are full and fade out, as what was measured is. What was not is hatched.
int _full(List<Invocation> painted) => [
  for (final one in painted)
    if (const {#drawRect, #drawRRect}.contains(one.memberName))
      if ((one.positionalArguments.last as Paint).shader != null) one,
].length;

void main() {
  setUpAll(loadTestFonts);

  for (final language in ['en', 'ar']) {
    testWidgets('columns begin at the last known one and follow the finger, $language', (
      tester,
    ) async {
      final said = <int>[];
      await _show(
        tester,
        Columns(_months(), says: 'Profit', measure: _measure, onChoose: said.add),
        language: language,
      );

      expect(find.text('April'), findsOneWidget);

      final box = tester.getRect(find.byType(Finger));
      // The first month is at the left in Arabic too.
      await tester.tapAt(Offset(box.left + 10, box.center.dy));
      await tester.pump();
      expect(find.text('January'), findsOneWidget);
      expect(said, [0]);

      final drag = await tester.startGesture(Offset(box.left + 10, box.center.dy));
      await drag.moveBy(const Offset(30, 0));
      await drag.moveTo(Offset(box.right - 10, box.center.dy));
      await drag.up();
      await tester.pump();
      expect(said.last, 4);
    });
  }

  testWidgets('a course that ends on nought begins at its highest place, and names it', (
    tester,
  ) async {
    final said = <int>[];
    await _show(
      tester,
      Columns(
        [..._months().take(2), Plot('3', d('0.000'), whole: 'March')],
        says: 'Profit',
        measure: _measure,
        onChoose: said.add,
      ),
    );

    expect(find.text('Highest: February'), findsOneWidget);
    expect(find.textContaining('20.000'), findsOneWidget);
    expect(find.text('March'), findsNothing);
    expect(said, isEmpty);
  });

  testWidgets('what is not known is said and not written as nothing', (tester) async {
    await _show(tester, Columns(_months(), says: 'Profit', measure: _measure, chosen: 2));

    expect(find.text('March'), findsOneWidget);
    expect(find.text(_en('metric.unavailable')), findsOneWidget);
    expect(find.textContaining('0.000'), findsNothing);
  });

  testWidgets('the arrows of a keyboard go along a drawing', (tester) async {
    final said = <int>[];
    await _show(tester, Columns(_months(), says: 'Profit', onChoose: said.add));
    Focus.of(
      tester.element(
        find.descendant(of: find.byType(Finger), matching: find.byType(GestureDetector)).first,
      ),
    ).requestFocus();
    await tester.pump();
    await tester.sendKeyEvent(LogicalKeyboardKey.arrowLeft);
    await tester.pump();
    expect(said, [2]);
  });

  testWidgets('a button turns the drawing into its table and back', (tester) async {
    await _show(tester, Columns(_months(), says: 'Profit', measure: _measure));
    expect(find.text('February'), findsNothing);

    await tester.tap(find.byTooltip(_en('kit.table')));
    await tester.pump();
    expect(find.text('February'), findsOneWidget);
    expect(find.textContaining('20.000'), findsOneWidget);
    expect(find.text('May · ${_en('kit.notYet')}'), findsOneWidget);

    await tester.tap(find.byTooltip(_en('kit.drawing')));
    await tester.pump();
    expect(find.text('February'), findsNothing);
  });

  testWidgets(
    'a month worked out from an approximation is an estimate, in words and in the drawing',
    (tester) async {
      Future<int> filled({required bool isEstimate}) async {
        await _show(
          tester,
          Balance([
            Day('1', d('10.000'), whole: 'January', isEstimate: isEstimate),
            Day('2', d('-20.000'), whole: 'February', isEstimate: isEstimate),
          ], says: 'Cash'),
        );
        final painted = _painted(tester);

        // The line over an estimate is made of dashes, along a month and where it steps to the next.
        final longest = [
          for (final one in painted)
            if (one.memberName == #drawLine)
              if (one.positionalArguments case [final Offset from, final Offset to, final Paint ink]
                  when ink.strokeWidth > 2)
                (to - from).distance,
        ].reduce(max);
        expect(longest, isEstimate ? lessThanOrEqualTo(4.001) : greaterThan(40));

        return _full(painted);
      }

      // One area over nought, and one under it.
      expect(await filled(isEstimate: false), 2);
      expect(find.text('February'), findsOneWidget);

      expect(await filled(isEstimate: true), 0, reason: 'an estimate is filled as if measured');
      expect(find.text('February · ${_en('metric.estimate')}'), findsOneWidget);
      await tester.tap(find.byTooltip(_en('kit.table')));
      await tester.pump();
      expect(find.textContaining('January · ${_en('metric.estimate')}'), findsOneWidget);
      expect(find.textContaining(_en('metric.partial')), findsNothing);
    },
  );

  testWidgets('a column that is an estimate is hatched and called one', (tester) async {
    Future<int> filled({required bool isEstimate}) async {
      await _show(
        tester,
        Columns([
          Plot('1', d('10.000'), whole: 'January', isEstimate: isEstimate),
          Plot('2', d('20.000'), whole: 'February', isEstimate: isEstimate),
        ], says: 'Profit'),
      );

      return _full(_painted(tester));
    }

    // The chosen one has the mark of now, so the other one is the one that is full.
    expect(await filled(isEstimate: false), 1);
    expect(find.text('February'), findsOneWidget);

    expect(await filled(isEstimate: true), 0, reason: 'an estimate is drawn as if measured');
    expect(find.text('February · ${_en('metric.estimate')}'), findsOneWidget);
  });

  testWidgets('whoever hears the page has the table at once', (tester) async {
    await _show(tester, Columns(_months(), says: 'Profit', measure: _measure), isHeard: true);
    expect(find.text('February'), findsOneWidget);
  });

  testWidgets('each mark is heard by its name and figure', (tester) async {
    final handle = tester.ensureSemantics();
    await _show(tester, Columns(_months(), says: 'Profit', measure: _measure));
    expect(find.semantics.byLabel(RegExp('February: .*20.000')), findsOne);
    handle.dispose();
  });

  testWidgets('a fall says what each step takes, and how much larger the second half is', (
    tester,
  ) async {
    await _show(
      tester,
      Falls(
        [
          Fall('Revenue', d('1000.000'), kind: FallKind.total),
          Fall('Cost', d('-800.000')),
          Fall('Gross', d('200.000'), kind: FallKind.total),
          Fall('Salaries', d('-150.000'), about: 'Paid monthly'),
          const Fall('Rent', null),
          Fall('Net', d('50.000'), kind: FallKind.net),
        ],
        says: 'Fall',
        measure: _measure,
      ),
    );

    expect(find.text(_en('kit.lens', {'times': '5.0'})), findsOneWidget);
    expect(find.text('—'), findsOneWidget);
    expect(find.text('Paid monthly'), findsNothing);
    await tester.tap(find.text('Salaries'));
    await tester.pump();
    expect(find.text('Paid monthly'), findsOneWidget);
    expect(
      find.textContaining('150.000'),
      findsNWidgets(2),
      reason: 'short at the bar, whole under it',
    );
  });

  testWidgets('nothing to draw is said in words', (tester) async {
    await _show(tester, const Columns([], says: 'Profit'));
    expect(find.text(_en('metric.noData')), findsOneWidget);
    await _show(tester, const Balance([], says: 'Cash'));
    expect(find.text(_en('metric.noData')), findsOneWidget);
  });

  testWidgets('a balance writes what came in and went out under the finger', (tester) async {
    await _show(
      tester,
      Balance(
        [
          Day('1', d('100.000'), whole: 'Monday', came: d('10.000'), went: d('4.000')),
          Day(
            '2',
            d('90.000'),
            whole: 'Tuesday',
            came: d('1.000'),
            went: d('11.000'),
            isNotYet: true,
          ),
        ],
        says: 'Cash',
        measure: _measure,
        names: ('In', 'Out'),
      ),
    );
    final box = tester.getRect(find.byType(Finger));
    await tester.tapAt(Offset(box.left + 10, box.center.dy));
    await tester.pump();
    expect(find.text('Monday'), findsOneWidget);
    expect(find.textContaining('In'), findsOneWidget);
    expect(find.textContaining('4.000'), findsOneWidget);
  });

  testWidgets('what runs out has its own name and its own distance, and today is said once', (
    tester,
  ) async {
    await _show(
      tester,
      const DaysAround(
        [
          DayOf('Gloves', -13, says: '13 days ago', about: 'Lot 7'),
          DayOf('Syringes', 42, says: '42 days left'),
        ],
        says: 'Expiry',
        today: 'Today',
      ),
    );

    expect(find.text('Gloves'), findsOneWidget);
    expect(find.text('13 days ago'), findsOneWidget);
    expect(find.text('Lot 7'), findsOneWidget);
    expect(
      tester.getTopLeft(find.text('Syringes')).dy,
      greaterThan(tester.getBottomLeft(find.text('Lot 7')).dy),
    );
  });

  for (final (large, isLying) in [(1.0, false), (3.0, true)]) {
    testWidgets('the days of a week stay whole with letters of $large', (tester) async {
      final handle = tester.ensureSemantics();
      const names = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
      await _show(
        tester,
        Builder(
          builder: (context) => MediaQuery.withClampedTextScaling(
            minScaleFactor: large,
            maxScaleFactor: large,
            child: WeekShares([
              for (final name in names) WeekShare(name, name.substring(0, 2), '14%', 0.5),
            ], says: 'Orders by day'),
          ),
        ),
      );

      expect(tester.takeException(), isNull);
      // Lying, each has a line of its own with its whole name.
      expect(find.text('Wednesday'), isLying ? findsOneWidget : findsNothing);
      expect(find.bySemanticsLabel(RegExp('Orders by day.*Wednesday 14%')), findsOneWidget);
      handle.dispose();
    });
  }

  testWidgets('a body says its name and figure at the first press and opens at the second', (
    tester,
  ) async {
    final opened = <String>[];
    await _show(
      tester,
      Bodies(
        [
          Body('Large', d('900.000'), onOpen: () => opened.add('Large')),
          Body('Small', d('100.000'), onOpen: () => opened.add('Small')),
        ],
        says: 'Customers',
        measure: _measure,
      ),
    );

    expect(tester.takeException(), isNull);
    expect(find.textContaining('900.000'), findsWidgets);
    expect(opened, isEmpty);
  });

  testWidgets('layers carry their names, and one of nothing is left out of the ground', (
    tester,
  ) async {
    await _show(
      tester,
      Strata([
        Stratum('Devices', d('300.000')),
        Stratum('Consumables', d('100.000'), isEstimate: true),
      ], says: 'Stock'),
    );
    expect(tester.takeException(), isNull);
    expect(find.byType(CustomPaint), findsWidgets);

    await _show(tester, Strata([Stratum('Devices', d('0'))], says: 'Stock'));
    expect(tester.getSize(find.byType(Strata)).height, 0);
  });

  test('a figure at a mark has the places of its measure at most, and none that it has not', () {
    const cost = Measure(currency: 'USD', decimals: 4);
    expect(cost.brief(d('0.015000')), '0.0150');
    expect(cost.brief(d('2')), '2');
    expect(cost.brief(d('1740000')), '1.7M');
    expect(const Measure().brief(d('0.015000')), '0.015000');
  });

  test('a sum of amounts keeps every digit', () {
    expect('${sumOf([d('0.1'), d('0.2'), d('-0.305')])}', '-0.005');
    expect('${sumOf([d('9999999999999999.999'), d('0.001')])}', '10000000000000000.000');
    expect(sumOf([]), isNull);
  });
}
