/// The reporting-currency control, and what "no override" looks like.
///
/// The filter's currency is nullable: null means the reader's own reporting currency, which
/// is the normal state. On the web that null drew a select with nothing in it — a labelled
/// empty box, which reads as a figure the page failed to load — and here it drew a row of
/// chips with none of them lit, which is quieter but says no more. Worse, a reader who had
/// chosen a currency could only get back to the default by tapping the lit chip a second
/// time: an undo that nothing on the screen offers.
///
/// So the default is a chip of its own, and these tests hold that.
library;

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/records.dart';
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/screens/filter_sheet.dart';

import 'fonts.dart';

FiltersController _controller() => FiltersController()
  ..available = const [
    Company(id: 1, name: 'First', displayName: 'First', currency: 'KWD'),
    Company(id: 2, name: 'Second', displayName: 'Second', currency: 'AED'),
  ];

Future<void> _openSheet(WidgetTester tester, FiltersController filters, {Locale? locale}) async {
  await tester.pumpWidget(
    MaterialApp(
      locale: locale ?? const Locale('en'),
      supportedLocales: const [Locale('ar'), Locale('en')],
      localizationsDelegates: const [
        Strings.delegate,
        ...GlobalMaterialLocalizations.delegates,
        GlobalWidgetsLocalizations.delegate,
      ],
      theme: withTestFont(AppTheme.light()),
      home: Builder(
        builder: (context) => Scaffold(
          body: Center(
            child: ElevatedButton(
              onPressed: () => showFilterSheet(context, filters),
              child: const Text('open'),
            ),
          ),
        ),
      ),
    ),
  );
  // The Strings delegate resolves asynchronously, so the first frame is empty.
  await tester.pumpAndSettle();
  await tester.tap(find.text('open'));
  await tester.pumpAndSettle();
}

void main() {
  _parsingTests();

  setUpAll(loadTestFonts);

  testWidgets('no override is a chip, and it is the one that is lit', (tester) async {
    final filters = _controller();
    await _openSheet(tester, filters);

    final chip = tester.widget<ChoiceChip>(find.widgetWithText(ChoiceChip, 'Default'));
    expect(
      chip.selected,
      isTrue,
      reason: 'null currency should read as the default, not as nothing',
    );

    for (final code in ['KWD', 'AED']) {
      expect(tester.widget<ChoiceChip>(find.widgetWithText(ChoiceChip, code)).selected, isFalse);
    }
  });

  testWidgets('a reader who chose a currency can get back to the default', (tester) async {
    final filters = _controller()..currency = 'AED';
    await _openSheet(tester, filters);

    expect(tester.widget<ChoiceChip>(find.widgetWithText(ChoiceChip, 'AED')).selected, isTrue);

    await tester.tap(find.widgetWithText(ChoiceChip, 'Default'));
    await tester.pumpAndSettle();

    expect(tester.widget<ChoiceChip>(find.widgetWithText(ChoiceChip, 'Default')).selected, isTrue);
    expect(tester.widget<ChoiceChip>(find.widgetWithText(ChoiceChip, 'AED')).selected, isFalse);
  });

  testWidgets('tapping a lit currency chip no longer silently clears it', (tester) async {
    // The old behaviour: the chip toggled, so a second tap on the current currency reset the
    // filter to the default with nothing to say it had. A chip that is already the answer
    // stays the answer.
    final filters = _controller()..currency = 'KWD';
    await _openSheet(tester, filters);

    await tester.tap(find.widgetWithText(ChoiceChip, 'KWD'));
    await tester.pumpAndSettle();

    expect(tester.widget<ChoiceChip>(find.widgetWithText(ChoiceChip, 'KWD')).selected, isTrue);
  });

  testWidgets('the default chip is written in Arabic too', (tester) async {
    await _openSheet(tester, _controller(), locale: const Locale('ar'));
    expect(find.widgetWithText(ChoiceChip, 'الافتراضية'), findsOneWidget);
  });
}

/// The payload the control actually receives.
///
/// Every test above builds `Company` through its constructor, so the parse that stands between
/// the API and the control was exercised by nothing — and it read three keys the API has never
/// sent. A currency row that can only appear when `currency` is non-null, fed by a parse that
/// always returned null, is a control that cannot be reached: it passed every test it had.
///
/// The map here is `CompanySummaryResource::toArray()` verbatim.
void _parsingTests() {
  group('Company.from', () {
    test('reads the keys CompanySummaryResource actually sends', () {
      final company = Company.from(const {
        'id': 4,
        'name': 'Premier Care',
        'odoo_name': 'Premier Care Co. W.L.L.',
        'currency_code': 'KWD',
        'accent_color': '#1D4ED8',
        'is_active': true,
      });

      expect(company.id, 4);
      expect(company.displayName, 'Premier Care', reason: 'the owner display override');
      expect(company.name, 'Premier Care Co. W.L.L.', reason: "Odoo's own name");
      expect(company.currency, 'KWD', reason: 'the reporting-currency control reads this');
      expect(company.color, '#1D4ED8');
    });

    test('falls back when the override is absent', () {
      final company = Company.from(const {'id': 5, 'odoo_name': 'Second Co.'});

      expect(company.displayName, 'Second Co.');
      expect(company.name, 'Second Co.');
      expect(company.currency, isNull);
    });
  });
}
