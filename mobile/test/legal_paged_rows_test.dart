/// A register of the law reads on by itself: under the finger in a window it runs out of, and without one where the whole
/// of it stands in the window and there is nothing to scroll. And a rule's conditions, each with what it came to.
library;

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/papers.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/kit/kit.dart' show WordLink;
import 'package:premier_dashboard/ui/screens/legal/law_pieces.dart';
import 'package:premier_dashboard/ui/screens/legal/searched_list.dart';

Future<void> _show(WidgetTester tester, Size window, Widget child) async {
  tester.view.physicalSize = window;
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);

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
      home: Scaffold(body: SingleChildScrollView(child: child)),
    ),
  );
  await tester.pumpAndSettle();
}

/// Three pages of four rows.
Json _page(int page) => {
  'data': [
    for (var at = 1; at <= 4; at++) {'name': 'Row $page.$at'},
  ],
  'meta': {'current_page': page, 'last_page': 3},
};

Widget _rows(List<int> asked, {double high = 100}) => PagedRows(
  first: _page(1),
  page: (page) async {
    asked.add(page);

    return _page(page);
  },
  line: (_) => const SizedBox.shrink(),
  row: (row) => SizedBox(height: high, child: Text('${row['name']}')),
);

void main() {
  testWidgets('in a window it does not fill, the next rows come until it does', (tester) async {
    final asked = <int>[];
    await _show(tester, const Size(1024, 700), _rows(asked));

    expect(asked, [2]);
    expect(find.text('Row 2.4'), findsOneWidget);
    expect(find.text('Row 3.1'), findsNothing);
  });

  testWidgets('in a window it runs out of, nothing is asked for before the reader moves', (
    tester,
  ) async {
    final asked = <int>[];
    await _show(tester, const Size(390, 300), _rows(asked, high: 200));
    expect(asked, isEmpty);

    await tester.drag(find.byType(SingleChildScrollView), const Offset(0, -300));
    await tester.pumpAndSettle();
    expect(asked, [2]);
  });

  testWidgets('whoever does not scroll brings the next rows by the press at the foot', (
    tester,
  ) async {
    final asked = <int>[];
    await _show(tester, const Size(390, 300), _rows(asked, high: 200));

    for (final page in [2, 3]) {
      tester.widget<WordLink>(find.widgetWithText(WordLink, 'Load more')).onPressed!();
      await tester.pumpAndSettle();
      expect(asked.last, page);
      expect(find.text('Row $page.4'), findsOneWidget);
    }
    expect(find.text('Load more'), findsNothing, reason: 'every row stands there');
    expect(asked, [2, 3]);
  });

  testWidgets('each condition of a rule says what it came to, and why', (tester) async {
    await _show(
      tester,
      const Size(390, 844),
      const ConditionTree({
        'text': {'en': 'All of these hold'},
        'state': 'unknown',
        'children': [
          {
            'text': {'en': 'It sells there'},
            'state': 'matched',
            'because': {'en': 'Its books show it.'},
          },
          {
            'text': {'en': 'It has a warehouse there'},
            'state': 'unknown',
            'because': {'en': 'Nobody has recorded it.'},
          },
        ],
      }),
    );

    expect(find.text('Met'), findsOneWidget);
    expect(find.text('Not known'), findsNWidgets(2));
    expect(find.text('Its books show it.'), findsOneWidget);
    expect(find.text('Nobody has recorded it.'), findsOneWidget);
    // One inside another, as the rule has them.
    expect(
      tester.getTopLeft(find.text('It sells there')).dx,
      greaterThan(tester.getTopLeft(find.text('All of these hold')).dx),
    );
  });
}
