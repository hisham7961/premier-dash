/// The two ways a screen offers a choice: a menu in place, and a sheet from the bottom edge.
///
/// The one property worth holding: the company a reader has chosen can be read whole, on the
/// narrowest handset this is opened on and at one and a half times the text size. A field that
/// cuts the name shows figures under a company the reader cannot identify.
library;

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/signs.dart';
import 'package:premier_dashboard/ui/widgets/choice_menu.dart';

import 'layout_fit.dart';

const _long = 'Fixture International General Trading and Contracting Company W.L.L.';
const _longAr = 'شركة المثال الدولية للتجارة العامة والمقاولات ذات المسؤولية المحدودة';

void main() {
  Future<void> open(WidgetTester tester, Widget child, {String locale = 'en'}) async {
    tester.view.physicalSize = const Size(360, 900);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);

    await tester.pumpWidget(
      MaterialApp(
        locale: Locale(locale),
        supportedLocales: const [Locale('ar'), Locale('en')],
        localizationsDelegates: const [
          Strings.delegate,
          ...GlobalMaterialLocalizations.delegates,
          GlobalWidgetsLocalizations.delegate,
        ],
        theme: AppTheme.light(),
        home: MediaQuery(
          data: const MediaQueryData(textScaler: TextScaler.linear(1.5)),
          child: Scaffold(
            body: Padding(padding: const EdgeInsets.all(16), child: child),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
  }

  for (final (locale, name) in const [('en', _long), ('ar', _longAr)]) {
    testWidgets('the chosen company is read whole, closed and open, in $locale', (tester) async {
      await open(
        tester,
        ChoiceMenu<int>(
          label: 'Company',
          value: 7,
          choices: [(7, name), const (8, 'Fixture Two')],
          onChanged: (_) {},
        ),
        locale: locale,
      );

      expect(tester.takeException(), isNull);
      expect(find.text(name), findsWidgets);
      expect(clippedIn(tester, find.byType(ChoiceMenu<int>)), isEmpty);

      await tester.tap(find.byType(ChoiceMenu<int>));
      await tester.pumpAndSettle();

      expect(tester.takeException(), isNull);
      expect(clippedIn(tester, find.byType(Scaffold)), isEmpty);
      expect(clippedIn(tester, find.byType(Overlay)), isEmpty);
    });

    testWidgets('a sheet of companies reads each one whole, in $locale', (tester) async {
      await open(
        tester,
        Builder(
          builder: (context) => TextButton(
            onPressed: () => showChoiceSheet<int>(
              context,
              title: 'Company',
              value: 7,
              choices: [(7, name, name), const (8, 'Fixture Two', null)],
            ),
            child: const Text('Open'),
          ),
        ),
        locale: locale,
      );
      await tester.tap(find.text('Open'));
      await tester.pumpAndSettle();

      expect(tester.takeException(), isNull);
      expect(find.text(name), findsNWidgets(2));
      expect(clippedIn(tester, find.byType(BottomSheet)), isEmpty);
    });
  }

  testWidgets('a sheet marks the one in force, answers with the one tapped, and with nothing when '
      'it is dismissed', (tester) async {
    int? chosen = -1;

    await open(
      tester,
      Builder(
        builder: (context) => TextButton(
          onPressed: () async => chosen = await showChoiceSheet<int>(
            context,
            title: 'Company',
            value: 7,
            choices: const [(7, 'One', 'Its books'), (8, 'Two', null)],
          ),
          child: const Text('Open'),
        ),
      ),
    );

    await tester.tap(find.text('Open'));
    await tester.pumpAndSettle();
    expect(find.byIcon(Signs.check), findsOneWidget);
    expect(find.text('Its books'), findsOneWidget);
    await tester.tap(find.text('Two'));
    await tester.pumpAndSettle();
    expect(chosen, 8);

    await tester.tap(find.text('Open'));
    await tester.pumpAndSettle();
    await tester.tapAt(const Offset(10, 10));
    await tester.pumpAndSettle();
    expect(chosen, isNull);
  });

  test('a company is named the way the server named it, and by its two names where it did not', () {
    const row = {'id': 7, 'name': 'Fixture One', 'name_ar': 'المثال الأولى'};
    const english = Strings(Locale('en'));
    const arabic = Strings(Locale('ar'));

    expect(legalEntityName(english, {...row, 'display_name': 'Server One'}), 'Server One');
    expect(legalEntityName(english, row), 'Fixture One');
    expect(legalEntityName(arabic, row), 'المثال الأولى');
  });
}
