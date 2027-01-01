/// A list that opens narrowed never says that there is nothing while its own opening hides something.
/// `backend/resources/js/lib/opening.test.mjs` holds the same of the web.
library;

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/models/compliance.dart' show Json;
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show ScopePick;
import 'package:premier_dashboard/ui/screens/legal/act_sheet.dart';
import 'package:premier_dashboard/ui/screens/legal/searched_list.dart' show RowGround;
import 'package:premier_dashboard/ui/screens/strategy/parts/listing.dart';
import 'package:premier_dashboard/ui/widgets/primitives.dart';

/// Without the marks that hold a figure together, and without the space that holds a count to the word it
/// counts: both are typesetting, and `strings_test.dart` holds the rule that the two stay on one line.
String _plain(String text) =>
    text.replaceAll(RegExp('[\u2066-\u2069]'), '').replaceAll('\u00A0', ' ');

Finder says(String words) => find.byWidgetPredicate(
  (one) => one is Text && _plain(one.data ?? one.textSpan?.toPlainText() ?? '').contains(words),
);

/// A register with [ended] entries that ended and none that did not.
Future<List<Map<String, String>>> show(
  WidgetTester tester, {
  String locale = 'en',
  int ended = 3,
  bool fails = false,
}) async {
  final asked = <Map<String, String>>[];
  Future<Json> ask(Map<String, String> filters, int page) async {
    asked.add(filters);
    if (filters['state'] == null) {
      return {
        'data': <Json>[],
        'meta': {'total': 0},
      };
    }
    if (fails) throw Exception('away');

    return {
      'data': [
        for (var n = 1; n <= ended; n++) {'id': n},
      ],
      'meta': {'total': ended},
    };
  }

  await tester.pumpWidget(
    MaterialApp(
      theme: AppTheme.light(),
      locale: Locale(locale),
      supportedLocales: const [Locale('en'), Locale('ar')],
      localizationsDelegates: const [
        Strings.delegate,
        ...GlobalMaterialLocalizations.delegates,
        GlobalWidgetsLocalizations.delegate,
      ],
      home: Scaffold(
        body: SingleChildScrollView(
          child: CenterList(
            title: 'Remedies',
            ask: ask,
            opening: const Opening('state', all: 'all', said: 'Going on'),
            filters: [
              FormAsk.choice('state', 'State', const [('all', 'All', null)]),
            ],
            none: (_, {required isNarrowed}) => 'None yet',
            row: (one) => ProseText('Entry ${one['id']}'),
          ),
        ),
      ),
    ),
  );
  await tester.pumpAndSettle();

  return asked;
}

void main() {
  testWidgets('its name, what narrows it, its count and its rows stand in one piece', (
    tester,
  ) async {
    void holds(List<Finder> parts) {
      final piece = find.byType(RowGround);
      expect(piece, findsOneWidget);
      for (final part in parts) {
        expect(find.descendant(of: piece, matching: part), findsWidgets);
      }
    }

    final name = find.text('Remedies');
    final pick = find.byType(ScopePick);
    await show(tester);
    expect(name, findsOneWidget);
    holds([name, pick, says('3 entries are hidden')]);

    await tester.tap(find.text('Show all entries'));
    await tester.pumpAndSettle();
    expect(name, findsOneWidget);
    holds([name, pick, says('3 results'), find.text('Entry 1'), find.text('Entry 3')]);
  });

  testWidgets('a register that could not be read still says which it is', (tester) async {
    await show(tester, fails: true);
    expect(says('Remedies'), findsOneWidget);
  });

  testWidgets('it says what it opens with and how many that hides, and leads to them', (
    tester,
  ) async {
    final asked = await show(tester);

    expect(asked, [
      <String, String>{},
      {'state': 'all'},
    ]);
    expect(find.text('None yet'), findsNothing);
    expect(says('Going on. Nothing fits that, and 3 entries are hidden'), findsOneWidget);

    await tester.tap(find.text('Show all entries'));
    await tester.pumpAndSettle();
    expect(find.text('Entry 3'), findsOneWidget);
    // The choice keeps its place on the line and says it narrows nothing: its name is read from where it
    // stands and is what whoever hears the page is told.
    expect(
      find.byWidgetPredicate(
        (one) => one is ScopePick && one.label == 'State' && one.value == 'All',
      ),
      findsOneWidget,
    );
  });

  testWidgets('with nothing behind its opening it says that there is nothing', (tester) async {
    await show(tester, ended: 0);

    expect(find.text('None yet'), findsOneWidget);
    expect(find.text('Show all entries'), findsNothing);
  });

  testWidgets('when what it hides cannot be asked it does not say that there is nothing', (
    tester,
  ) async {
    await show(tester, fails: true);

    expect(find.text('None yet'), findsNothing);
  });

  testWidgets('it says so in Arabic with the form that goes with the number', (tester) async {
    await show(tester, locale: 'ar', ended: 11);

    expect(says('سجلاً مخفياً'), findsOneWidget);
  });
}
