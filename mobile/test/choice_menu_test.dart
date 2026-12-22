/// The menu every legal screen chooses a company with.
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
        EntityMenu(
          entities: const [
            {'id': 7, 'name': _long, 'name_ar': _longAr},
            {'id': 8, 'name': 'Fixture Two', 'name_ar': 'المثال الثانية'},
          ],
          value: 7,
          onChanged: (_) {},
        ),
        locale: locale,
      );

      expect(tester.takeException(), isNull);
      expect(find.text(name), findsWidgets);
      expect(clippedIn(tester, find.byType(EntityMenu)), isEmpty);

      await tester.tap(find.byType(EntityMenu));
      await tester.pumpAndSettle();

      expect(tester.takeException(), isNull);
      expect(clippedIn(tester, find.byType(Scaffold)), isEmpty);
      expect(clippedIn(tester, find.byType(Overlay)), isEmpty);
    });
  }

  testWidgets('the name is the server’s, and a choice comes back as the entity’s id', (
    tester,
  ) async {
    int? chosen;

    await open(
      tester,
      EntityMenu(
        entities: const [
          {
            'id': 7,
            'name': 'Fixture One',
            'name_ar': 'المثال الأولى',
            'display_name': 'Server One',
          },
          {
            'id': 8,
            'name': 'Fixture Two',
            'name_ar': 'المثال الثانية',
            'display_name': 'Server Two',
          },
        ],
        value: 7,
        onChanged: (value) => chosen = value,
      ),
    );

    expect(find.text('Server One'), findsWidgets);
    expect(find.text('Fixture One'), findsNothing);

    await tester.tap(find.byType(EntityMenu));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Server Two').last);
    await tester.pumpAndSettle();

    expect(chosen, 8);
  });
}
