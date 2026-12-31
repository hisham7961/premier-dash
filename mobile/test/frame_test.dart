/// The frame of the app: the bar and the dock, the companies under the thumb, and two pages beside each
/// other where the window has room for them.
library;

import 'package:cupertino_ui/cupertino_ui.dart' show GlobalCupertinoLocalizations;
import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/models/records.dart' show Company;
import 'package:premier_dashboard/state/app_state.dart';
import 'package:premier_dashboard/ui/kit/kit.dart';
import 'package:premier_dashboard/ui/widgets/company_switch.dart';

import 'fonts.dart';

/// The app around [home].
Widget inTheme(Widget home, {String locale = 'en'}) => MaterialApp(
  theme: AppTheme.dark(),
  locale: Locale(locale),
  supportedLocales: const [Locale('ar'), Locale('en')],
  localizationsDelegates: const [
    Strings.delegate,
    GlobalMaterialLocalizations.delegate,
    GlobalWidgetsLocalizations.delegate,
    GlobalCupertinoLocalizations.delegate,
  ],
  home: home,
);

void main() {
  setUpAll(loadTestFonts);

  testWidgets('every place says its name, also where the bar has no room for it', (tester) async {
    for (final wide in const [390.0, 300.0]) {
      await tester.binding.setSurfaceSize(Size(wide, 400));
      final chosen = <int>[];
      await tester.pumpWidget(
        inTheme(
          Scaffold(
            bottomNavigationBar: PlaceBar(
              places: [
                for (final name in const ['Home', 'Sales', 'Finance', 'Inventory', 'More'])
                  (name: name, sign: Signs.home, count: 0),
              ],
              chosen: 2,
              onChoose: chosen.add,
              beside: const SizedBox(width: 58, height: 58),
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      for (final (index, name) in const ['Home', 'Sales', 'Finance', 'Inventory', 'More'].indexed) {
        final place = find.bySemanticsLabel(RegExp('^$name\n'));
        expect(place, findsOneWidget);
        expect(tester.getSize(place).height, greaterThanOrEqualTo(44));
        await tester.tap(place);
        expect(chosen.last, index);
      }
      // The one that is open is written where its mark has the room for it; the others are signs that say their names.
      expect(find.text('Finance'), wide > 350 ? findsOneWidget : findsNothing);
      expect(find.text('Inventory'), findsNothing);
    }
    await tester.binding.setSurfaceSize(null);
  });

  testWidgets('few places are all written, and the page goes out over them', (tester) async {
    await tester.binding.setSurfaceSize(const Size(390, 400));
    final chosen = <int>[];
    await tester.pumpWidget(
      inTheme(
        Scaffold(
          extendBody: true,
          bottomNavigationBar: PlaceBar(
            places: [
              for (final name in const ['Home', 'More']) (name: name, sign: Signs.home, count: 0),
            ],
            chosen: 0,
            onChoose: chosen.add,
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Home'), findsOneWidget);
    await tester.tap(find.text('More'));
    expect(chosen, [1]);
    expect(
      tester.getRect(find.byKey(const ValueKey('fade'))).top,
      lessThan(tester.getRect(find.text('More')).top - 20),
    );
    await tester.binding.setSurfaceSize(null);
  });

  group('the companies under the thumb', () {
    FiltersController held({bool combines = true}) => FiltersController()
      ..setCanCombine(combines)
      ..setAvailable(
        const [
          Company(id: 1, name: 'Cedar Medical', displayName: 'Cedar Medical'),
          Company(id: 2, name: 'Cedar Holding', displayName: 'Cedar Holding'),
        ],
        landing: const [1],
      );

    Future<void> stroke(WidgetTester tester, double far) async {
      await tester.drag(find.byType(WhoseKey), Offset(far, 0));
      await tester.pump(const Duration(milliseconds: 500));
      await tester.pumpAndSettle();
    }

    for (final (language, onward) in const [('en', -60.0), ('ar', 60.0)]) {
      testWidgets('a stroke takes the next one along the line, in $language', (tester) async {
        final filters = held();
        await tester.pumpWidget(
          inTheme(
            Scaffold(
              body: Center(child: CompanySwitch(filters: filters)),
            ),
            locale: language,
          ),
        );
        await tester.pump();
        expect(find.text('Medical'), findsOneWidget);
        await stroke(tester, onward);
        expect(filters.companyIds, {2});
        expect(find.text('Holding'), findsOneWidget);
        await stroke(tester, onward);
        expect(filters.companyIds, {1, 2});
        await stroke(tester, -onward);
        expect(filters.companyIds, {2});
      });
    }

    testWidgets('only the one the thumb stops at is chosen', (tester) async {
      final filters = held();
      final told = <Set<int>>[];
      filters.onCompaniesChosen = told.add;
      await tester.pumpWidget(
        inTheme(
          Scaffold(
            body: Center(child: CompanySwitch(filters: filters)),
          ),
        ),
      );
      await tester.pump();
      await tester.drag(find.byType(WhoseKey), const Offset(-60, 0));
      await tester.pump(const Duration(milliseconds: 100));
      await tester.drag(find.byType(WhoseKey), const Offset(-60, 0));
      await tester.pump(const Duration(milliseconds: 500));
      expect(told, [
        {1, 2},
      ]);
    });

    testWidgets('whoever may not add companies up is not offered all of them', (tester) async {
      final filters = held(combines: false);
      await tester.pumpWidget(
        inTheme(
          Scaffold(
            body: Center(child: CompanySwitch(filters: filters)),
          ),
        ),
      );
      await tester.pump();
      await stroke(tester, -60);
      await stroke(tester, -60);
      expect(filters.companyIds, {1});
      await tester.tap(find.byType(WhoseKey));
      await tester.pumpAndSettle();
      expect(find.byType(ListTile), findsNWidgets(2));
      await tester.tap(find.widgetWithText(ListTile, 'Cedar Holding'));
      await tester.pumpAndSettle();
      expect(filters.companyIds, {2});
    });

    test('names keep what tells them apart', () {
      expect(toldApart(['Cedar Medical Supplies', 'Cedar Holding', 'Dana']), [
        'Medical Supplies',
        'Holding',
        'Dana',
      ]);
      expect(toldApart(['Cedar', 'Cedar Holding']), ['Cedar', 'Holding']);
      expect(toldApart(['Same Name', 'Same Name']), ['Same Name', 'Same Name']);
    });
  });

  group('two pages beside each other', () {
    Widget page(String name, {String? opens}) => Scaffold(
      appBar: HeadBar(title: Text(name)),
      body: Builder(
        builder: (context) => TextButton(
          onPressed: opens == null
              ? null
              : () => openPage<void>(context, page(opens, opens: '$opens+')),
          child: Text('from $name'),
        ),
      ),
    );

    testWidgets('what a list opens stands beside it, and the next one in its place', (
      tester,
    ) async {
      await tester.binding.setSurfaceSize(const Size(1000, 800));
      await tester.pumpWidget(inTheme(Panes(child: page('list', opens: 'record'))));
      await tester.pumpAndSettle();
      expect(tester.getSize(find.widgetWithText(Scaffold, 'list')).width, 1000);

      await tester.tap(find.text('from list'));
      await tester.pumpAndSettle();
      expect(find.text('list'), findsOneWidget);
      expect(tester.getSize(find.widgetWithText(Scaffold, 'list')).width, 500);
      expect(tester.getSize(find.widgetWithText(Scaffold, 'record')).width, 500);

      // From there a page goes on top, and is gone back from.
      await tester.tap(find.text('from record'));
      await tester.pumpAndSettle();
      expect(find.text('record+'), findsOneWidget);
      expect(find.byType(BackButton), findsOneWidget);

      // The list opens another in the place of both.
      await tester.tap(find.text('from list'));
      await tester.pumpAndSettle();
      expect(find.text('record+'), findsNothing);
      expect(find.byType(BackButton), findsNothing);

      // Back takes away what stands beside the list first.
      await tester.binding.handlePopRoute();
      await tester.pumpAndSettle();
      expect(find.text('record'), findsNothing);
      expect(tester.getSize(find.widgetWithText(Scaffold, 'list')).width, 1000);
      await tester.binding.setSurfaceSize(null);
    });

    testWidgets('both are heard, and what a page opens silences that page alone', (tester) async {
      final heard = tester.ensureSemantics();
      await tester.binding.setSurfaceSize(const Size(1000, 800));
      await tester.pumpWidget(inTheme(Panes(child: page('list', opens: 'record'))));
      await tester.pumpAndSettle();
      await tester.tap(find.text('from list'));
      await tester.pumpAndSettle();
      expect(find.semantics.byLabel('from list'), findsOne);
      expect(find.semantics.byLabel('from record'), findsOne);

      await tester.tap(find.text('from record'));
      await tester.pumpAndSettle();
      expect(find.semantics.byLabel('from list'), findsOne);
      expect(find.semantics.byLabel('from record'), findsNothing);
      expect(find.semantics.byLabel('from record+'), findsOne);
      await tester.binding.setSurfaceSize(null);
      heard.dispose();
    });

    testWidgets('a sheet lies over both, and what it opens stands beside the list', (tester) async {
      await tester.binding.setSurfaceSize(const Size(1000, 800));
      await tester.pumpWidget(
        inTheme(
          Row(
            children: [
              const SizedBox(width: 100, child: Text('rail')),
              Expanded(
                child: Panes(
                  child: Scaffold(
                    body: Builder(
                      builder: (list) => TextButton(
                        onPressed: () => openSheet<void>(
                          list,
                          title: 'choices',
                          fits: true,
                          builder: (sheet) => TextButton(
                            onPressed: () {
                              Navigator.of(sheet).pop();
                              openPage<void>(sheet, page('record'));
                            },
                            child: const Text('on'),
                          ),
                        ),
                        child: const Text('ask'),
                      ),
                    ),
                  ),
                ),
              ),
            ],
          ),
        ),
      );
      await tester.pumpAndSettle();
      expect(find.text('rail').hitTestable(), findsOneWidget);
      await tester.tap(find.text('ask'));
      await tester.pumpAndSettle();
      expect(find.text('choices'), findsOneWidget);
      expect(find.text('rail').hitTestable(), findsNothing);
      expect(find.text('ask').hitTestable(), findsNothing);

      await tester.tap(find.text('on'));
      await tester.pumpAndSettle();
      expect(find.text('choices'), findsNothing);
      expect(find.text('rail').hitTestable(), findsOneWidget);
      expect(tester.getSize(find.widgetWithText(Scaffold, 'record')).width, 450);
      await tester.binding.setSurfaceSize(null);
    });

    testWidgets('a phone has one page', (tester) async {
      await tester.pumpWidget(inTheme(page('list', opens: 'record')));
      await tester.pump();
      await tester.tap(find.text('from list'));
      await tester.pumpAndSettle();
      expect(find.text('list'), findsNothing);
      expect(find.text('record'), findsOneWidget);
    });
  });
}
