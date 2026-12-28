/// A long list of records: one sheet of rows with a line between them, and a name of the other script at
/// the edge where the reader begins.
library;

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/records.dart' as api show Page;
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/screens/list_screens.dart';
import 'package:premier_dashboard/ui/widgets/primitives.dart';

Future<void> _list(WidgetTester tester, String locale) async {
  tester.view.physicalSize = const Size(390, 844);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);

  await tester.pumpWidget(
    MaterialApp(
      theme: AppTheme.light(),
      locale: Locale(locale),
      supportedLocales: const [Locale('ar'), Locale('en')],
      localizationsDelegates: const [
        Strings.delegate,
        ...GlobalMaterialLocalizations.delegates,
        GlobalWidgetsLocalizations.delegate,
      ],
      home: Scaffold(
        body: PagedList<String>(
          emptyText: '-',
          fetch: (page) async => api.Page<String>(
            rows: const ['Example Clinic', 'عيادة المثال', 'Example Pharmacy'],
            page: 1,
            lastPage: 1,
            total: 3,
          ),
          itemBuilder: (context, name) => Card(
            child: ListTile(
              title: Text(
                name,
                textAlign: readersEdge(context),
                textDirection: directionOf(name),
                maxLines: 1,
              ),
            ),
          ),
        ),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('its records stand in one sheet, and none has a ground of its own', (tester) async {
    await _list(tester, 'en');

    expect(find.byType(DecoratedSliver), findsOneWidget);
    // A register is a panel: no hairline runs between two rows (`SYSTEM.md`, 28 December).
    expect(find.byType(Divider), findsNothing, reason: 'no line between two rows');
    for (final card in tester.widgetList<Material>(
      find.descendant(of: find.byType(Card), matching: find.byType(Material)),
    )) {
      expect((card.color?.a ?? 0) == 0 || card.type == MaterialType.transparency, isTrue);
    }
    // What holds one row apart from the next is the room between their words: more than there is between the lines of one.
    final cards = find.byType(Card);
    Rect words(int at) => tester
        .widgetList<Text>(find.descendant(of: cards.at(at), matching: find.byType(Text)))
        .map((one) => tester.getRect(find.byWidget(one)))
        .reduce((all, one) => all.expandToInclude(one));
    expect(words(1).top - words(0).bottom, greaterThanOrEqualTo(Space.five));
  });

  for (final (locale, edge) in [('ar', TextAlign.right), ('en', TextAlign.left)]) {
    testWidgets('names of both scripts begin at the same edge ($locale)', (tester) async {
      await _list(tester, locale);

      final names = tester.widgetList<Text>(
        find.descendant(of: find.byType(Card), matching: find.byType(Text)),
      );
      expect(names, hasLength(3));
      expect(names.map((one) => one.textAlign).toSet(), {edge});
    });
  }
}
