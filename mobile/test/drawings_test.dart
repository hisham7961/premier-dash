/// What the drawings of the kit hold: the finger chooses, time runs from left to right in both languages,
/// what is not known is not drawn as nothing, and everything drawn can be read as a table.
library;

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

  test('a sum of amounts keeps every digit', () {
    expect('${sumOf([d('0.1'), d('0.2'), d('-0.305')])}', '-0.005');
    expect('${sumOf([d('9999999999999999.999'), d('0.001')])}', '10000000000000000.000');
    expect(sumOf([]), isNull);
  });
}
