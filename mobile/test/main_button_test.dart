/// The one button of a page: it never swallows a press.
library;

import 'package:flutter_localizations/flutter_localizations.dart'
    hide GlobalCupertinoLocalizations, GlobalMaterialLocalizations;
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:premier_dashboard/l10n/strings.dart';
import 'package:premier_dashboard/theme/app_theme.dart';
import 'package:premier_dashboard/ui/screens/legal/main_button.dart';

const _waits = {
  'en': 'What this needs is still on its way to the page. Press again in a moment.',
  'ar': 'ما يحتاجه هذا الزر لم يصل إلى الصفحة بعد. اضغط مرة أخرى بعد لحظة.',
};

void main() {
  for (final MapEntry(key: locale, value: words) in _waits.entries) {
    testWidgets('a press before the list has arrived says what it waits for, in $locale', (
      tester,
    ) async {
      var opened = 0;
      VoidCallback? act;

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
          home: Scaffold(floatingActionButton: MainButton('Open a case', () => act)),
        ),
      );
      await tester.pumpAndSettle();

      await tester.tap(find.byType(MainButton));
      await tester.pump();
      expect(find.text(words), findsOneWidget);
      expect(opened, 0);

      act = () => opened++;
      await tester.tap(find.byType(FloatingActionButton), warnIfMissed: false);
      await tester.pumpAndSettle();
      expect(opened, 1);
    });
  }
}
